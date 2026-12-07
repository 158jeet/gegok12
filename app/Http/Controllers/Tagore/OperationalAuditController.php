<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class OperationalAuditController extends Controller
{
    public function index(Request $request): View
    {
        $roles = $this->roles($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);
        $institutionIds = $this->institutionIds($request, $roles);

        $alerts = DB::table('tagore_operational_alerts as a')
            ->leftJoin('tagore_institutions as i', 'i.id', '=', 'a.institution_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.assigned_to')
            ->whereIn('a.institution_id', $institutionIds ?: [-1])
            ->orderByRaw("CASE a.status WHEN 'open' THEN 0 WHEN 'acknowledged' THEN 1 ELSE 2 END")
            ->orderByDesc('a.triggered_at')->limit(200)
            ->get(['a.*', 'i.display_name as institution_name', 'u.name as assignee_name']);

        $instances = DB::table('tagore_operational_audit_instances as a')
            ->join('tagore_institutions as i', 'i.id', '=', 'a.institution_id')
            ->leftJoin('users as u', 'u.id', '=', 'a.assignee_user_id')
            ->whereIn('a.institution_id', $institutionIds ?: [-1])
            ->whereIn('a.status', ['pending', 'overdue', 'submitted', 'submitted_late', 'failed'])
            ->orderBy('a.due_at')->limit(200)
            ->get(['a.*', 'i.display_name as institution_name', 'u.name as assignee_name']);

        $assignableUsers = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('users as u', 'u.id', '=', 'ur.user_id')
            ->whereIn('ur.institution_id', $institutionIds ?: [-1])
            ->where('ur.status', 'active')->whereNull('u.deleted_at')
            ->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR', 'ACCOUNTS', 'HR', 'HOSTEL_SUPERINTENDENT', 'WARDEN', 'MESS_INCHARGE', 'TRANSPORT_INCHARGE'])
            ->select('u.id', 'u.name', 'ur.institution_id', 'r.code as role_code')
            ->distinct()->orderBy('u.name')->get();

        return view('tagore.audits.index', compact('alerts', 'instances', 'assignableUsers', 'roles'));
    }

    public function myIndex(Request $request): View
    {
        $instances = DB::table('tagore_operational_audit_instances')
            ->where('assignee_user_id', $request->user()->id)
            ->whereIn('status', ['pending', 'overdue'])
            ->orderBy('due_at')
            ->limit(100)
            ->get();

        foreach ($instances as $instance) {
            $snapshot = json_decode((string) $instance->template_snapshot_json, true, 512, JSON_THROW_ON_ERROR);
            $instance->controls = $snapshot['controls'] ?? [];
            $instance->title = $snapshot['title'] ?? $instance->template_code;
        }

        return view('tagore.audits.my', compact('instances'));
    }

    public function submit(Request $request, int $instanceId)
    {
        $data = $request->validate([
            'responses' => ['required', 'array', 'min:1'],
            'responses.*.control_key' => ['required', 'string', 'max:100'],
            'responses.*.evidence_class' => ['required', 'in:B,C'],
            'responses.*.value' => ['nullable', 'string', 'max:10000'],
        ]);

        app(\App\Services\Tagore\OperationalAuditService::class)->submit(
            $instanceId,
            (int) $request->user()->id,
            $data['responses']
        );

        return back()->with('success', 'Your operational audit has been submitted for independent review.');
    }

    public function acknowledge(Request $request, int $alertId)
    {
        $roles = $this->roles($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);

        DB::transaction(function () use ($request, $roles, $alertId): void {
            $alert = DB::table('tagore_operational_alerts')->where('id', $alertId)->lockForUpdate()->first();
            abort_unless($alert, 404);
            abort_unless(in_array((int) $alert->institution_id, $this->institutionIds($request, $roles), true), 403);
            abort_unless($alert->status === 'open', 409, 'Only open alerts can be acknowledged.');

            DB::table('tagore_operational_alerts')->where('id', $alertId)->update([
                'status' => 'acknowledged', 'acknowledged_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('tagore_operational_alert_events')->insert([
                'alert_id' => $alertId, 'actor_user_id' => $request->user()->id,
                'event_type' => 'acknowledged',
                'payload_json' => json_encode(['previous_status' => 'open'], JSON_THROW_ON_ERROR),
                'occurred_at' => now(),
            ]);
        });

        return back()->with('success', 'Alert acknowledged and recorded in its event history.');
    }

    public function assign(Request $request, int $alertId)
    {
        $data = $request->validate(['assignee_user_id' => ['required', 'integer', 'min:1']]);
        $roles = $this->roles($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);

        DB::transaction(function () use ($request, $roles, $alertId, $data): void {
            $alert = DB::table('tagore_operational_alerts')->where('id', $alertId)->lockForUpdate()->first();
            abort_unless($alert, 404);
            abort_unless(in_array((int) $alert->institution_id, $this->institutionIds($request, $roles), true), 403);
            abort_unless(in_array($alert->status, ['open', 'acknowledged'], true), 409, 'Resolved alerts cannot be reassigned.');

            $assignee = DB::table('tagore_user_roles as ur')
                ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                ->join('users as u', 'u.id', '=', 'ur.user_id')
                ->where('ur.user_id', (int) $data['assignee_user_id'])
                ->where('ur.status', 'active')->whereNull('u.deleted_at')
                ->where('ur.institution_id', (int) $alert->institution_id)
                ->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR', 'ACCOUNTS', 'HR', 'HOSTEL_SUPERINTENDENT', 'WARDEN', 'MESS_INCHARGE', 'TRANSPORT_INCHARGE'])
                ->first(['u.id', 'r.code']);

            abort_unless($assignee, 422, 'The selected assignee must have an active eligible role in this institution.');
            DB::table('tagore_operational_alerts')->where('id', $alertId)->update([
                'assigned_to' => $assignee->id, 'updated_at' => now(),
            ]);
            DB::table('tagore_operational_alert_events')->insert([
                'alert_id' => $alertId, 'actor_user_id' => $request->user()->id,
                'event_type' => 'reassigned',
                'payload_json' => json_encode([
                    'previous_assignee_user_id' => $alert->assigned_to,
                    'assignee_user_id' => (int) $assignee->id, 'assignee_role' => $assignee->code,
                ], JSON_THROW_ON_ERROR),
                'occurred_at' => now(),
            ]);
        });

        return back()->with('success', 'Alert assignment updated and recorded in its event history.');
    }

    public function verify(Request $request, int $instanceId)
    {
        $data = $request->validate([
            'passed' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $roles = $this->roles($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);

        $instance = DB::table('tagore_operational_audit_instances')->where('id', $instanceId)->first();
        abort_unless($instance, 404);
        abort_unless(in_array((int) $instance->institution_id, $this->institutionIds($request, $roles), true), 403);

        app(\App\Services\Tagore\OperationalAuditService::class)->verify(
            $instanceId,
            (int) $request->user()->id,
            (bool) $data['passed'],
            $data['notes'] ?? null
        );

        return back()->with('success', 'Independent audit verification recorded.');
    }

    private function roles(Request $request)
    {
        return DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $request->user()->id)->where('ur.status', 'active')
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', now()->toDateString()))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', now()->toDateString()))
            ->pluck('r.code')->map(fn ($code) => strtoupper($code));
    }

    private function institutionIds(Request $request, $roles): array
    {
        if ($roles->contains('OWNER')) {
            return DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $request->user()->id)->where('ur.status', 'active')
            ->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR'])
            ->whereNotNull('ur.institution_id')
            ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
