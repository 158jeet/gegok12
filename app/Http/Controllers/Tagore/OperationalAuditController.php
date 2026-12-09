<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Services\Tagore\OperationalAuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;
use Illuminate\Support\Str;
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

        $evidence = DB::table('tagore_operational_audit_evidence as e')
            ->join('tagore_operational_audit_responses as r', 'r.id', '=', 'e.response_id')
            ->whereIn('e.institution_id', $institutionIds ?: [-1])
            ->orderByDesc('e.created_at')
            ->get(['e.*', 'r.control_key']);

        $integrity = [];
        $auditService = app(OperationalAuditService::class);
        foreach ($instances as $instance) {
            $integrity[(int) $instance->id] = $auditService->verifyEventIntegrity((int) $instance->id);
        }

        $assignableUsers = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('users as u', 'u.id', '=', 'ur.user_id')
            ->whereIn('ur.institution_id', $institutionIds ?: [-1])
            ->where('ur.status', 'active')->whereNull('u.deleted_at')
            ->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR', 'ACCOUNTS', 'HR', 'HOSTEL_SUPERINTENDENT', 'WARDEN', 'MESS_INCHARGE', 'TRANSPORT_INCHARGE'])
            ->select('u.id', 'u.name', 'ur.institution_id', 'r.code as role_code')
            ->distinct()->orderBy('u.name')->get();

        return view('tagore.audits.index', compact('alerts', 'instances', 'assignableUsers', 'roles', 'evidence', 'integrity'));
    }

    public function myIndex(Request $request): View
    {
        $instances = DB::table('tagore_operational_audit_instances')
            ->where('assignee_user_id', $request->user()->id)
            ->whereIn('status', ['pending', 'overdue', 'submitted', 'submitted_late', 'failed', 'verified'])
            ->orderByRaw("CASE WHEN status IN ('pending', 'overdue') THEN 0 ELSE 1 END")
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
            'responses.*.evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:10240'],
        ]);

        $storedPaths = [];

        try {
            DB::transaction(function () use ($request, $instanceId, $data, &$storedPaths): void {
                // Check ownership before any writes; the service repeats this
                // check under its own row lock as the authoritative guard.
                $instance = DB::table('tagore_operational_audit_instances')
                    ->where('id', $instanceId)->lockForUpdate()->first();
                abort_unless($instance, 404);
                abort_unless((int) $instance->assignee_user_id === (int) $request->user()->id, 403);

                app(OperationalAuditService::class)->submit(
                    $instanceId,
                    (int) $request->user()->id,
                    $data['responses']
                );

                foreach ($request->file('responses', []) as $index => $responseFiles) {
                    $file = $responseFiles['evidence'] ?? null;
                    if (!$file || !$file->isValid()) {
                        continue;
                    }

                    $controlKey = (string) ($data['responses'][$index]['control_key'] ?? '');
                    $response = DB::table('tagore_operational_audit_responses')
                        ->where('instance_id', $instanceId)
                        ->where('submitted_by', $request->user()->id)
                        ->where('control_key', $controlKey)
                        ->orderByDesc('id')
                        ->first();
                    abort_unless($response, 422, 'The uploaded evidence could not be matched to its audit control.');

                    $sha256 = hash_file('sha256', $file->getRealPath());
                    $duplicate = DB::table('tagore_operational_audit_evidence')
                        ->where('institution_id', $instance->institution_id)
                        ->where('sha256', $sha256)
                        ->first();

                    $storedName = Str::uuid().'.'.$file->guessExtension();
                    $path = Storage::disk('local')->putFileAs(
                        'tagore-audit-evidence/'.$instanceId,
                        $file,
                        $storedName
                    );
                    if (!$path) {
                        throw new \RuntimeException('Evidence could not be stored securely.');
                    }
                    $storedPaths[] = $path;

                    DB::table('tagore_operational_audit_evidence')->insert([
                        'instance_id' => $instanceId,
                        'response_id' => $response->id,
                        'institution_id' => $instance->institution_id,
                        'uploaded_by' => $request->user()->id,
                        'disk' => 'local',
                        'path' => $path,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                        'mime_type' => (string) $file->getMimeType(),
                        'size_bytes' => (int) $file->getSize(),
                        'sha256' => $sha256,
                        'duplicate_of_id' => $duplicate->id ?? null,
                        'review_status' => $duplicate ? 'possible_reuse' : 'unverified',
                        'created_at' => now(),
                    ]);
                }
            });
        } catch (Throwable $exception) {
            // Database transactions cannot roll back filesystem writes. Remove
            // every file written by this request if any DB step fails.
            foreach ($storedPaths as $path) {
                Storage::disk('local')->delete($path);
            }
            throw $exception;
        }

        return back()->with('success', 'Your operational audit and attached evidence have been submitted for independent review.');
    }

    public function downloadEvidence(Request $request, int $evidenceId)
    {
        $roles = $this->roles($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);
        $evidence = DB::table('tagore_operational_audit_evidence')->where('id', $evidenceId)->first();
        abort_unless($evidence, 404);
        abort_unless(in_array((int) $evidence->institution_id, $this->institutionIds($request, $roles), true), 403);
        abort_unless(Storage::disk($evidence->disk)->exists($evidence->path), 404);

        return Storage::disk($evidence->disk)->download($evidence->path, $evidence->original_name);
    }


    public function reviewEvidence(Request $request, int $evidenceId)
    {
        $data = $request->validate([
            'decision' => ['required', 'in:accepted,rejected'],
            'review_notes' => ['nullable', 'string', 'max:2000'],
        ]);
        $roles = $this->roles($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);

        $evidence = DB::table('tagore_operational_audit_evidence')->where('id', $evidenceId)->first();
        abort_unless($evidence, 404);
        abort_unless(in_array((int) $evidence->institution_id, $this->institutionIds($request, $roles), true), 403);
        abort_unless((int) $evidence->uploaded_by !== (int) $request->user()->id, 403, 'Evidence must be reviewed by someone other than its submitter.');
        abort_unless(in_array($evidence->review_status, ['unverified', 'possible_reuse'], true), 409, 'This evidence has already received an independent review.');
        abort_unless($evidence->disk === 'local', 422, 'Unexpected evidence storage location.');

        $exists = Storage::disk('local')->exists($evidence->path);
        $actualHash = $exists ? hash_file('sha256', Storage::disk('local')->path($evidence->path)) : null;
        $hashMatches = is_string($actualHash) && hash_equals((string) $evidence->sha256, $actualHash);
        $decision = $hashMatches ? $data['decision'] : 'rejected';
        $notes = $data['review_notes'] ?? null;
        if (!$hashMatches) {
            $notes = trim(($notes ? $notes.' ' : '').'System check: stored file missing or SHA-256 fingerprint mismatch.');
        }

        DB::transaction(function () use ($request, $evidence, $decision, $notes, $hashMatches): void {
            DB::table('tagore_operational_audit_evidence')->where('id', $evidence->id)->update([
                'review_status' => $decision,
                'reviewed_by' => $request->user()->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);

            app(OperationalAuditService::class)->recordSystemEvent(
                (int) $evidence->instance_id,
                'evidence_reviewed',
                [
                    'evidence_id' => (int) $evidence->id,
                    'decision' => $decision,
                    'sha256_match' => $hashMatches,
                    'reviewed_by' => (int) $request->user()->id,
                    'notes' => $notes,
                ]
            );
        });

        if (!$hashMatches) {
            return back()->withErrors(['evidence' => 'The file failed its integrity check and has been marked rejected.']);
        }

        return back()->with('success', 'Evidence review recorded in the audit event history.');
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
            DB::table('tagore_operational_alerts')->where('id', $alertId)->update(['status' => 'acknowledged', 'acknowledged_at' => now(), 'updated_at' => now()]);
            DB::table('tagore_operational_alert_events')->insert([
                'alert_id' => $alertId, 'actor_user_id' => $request->user()->id, 'event_type' => 'acknowledged',
                'payload_json' => json_encode(['previous_status' => 'open'], JSON_THROW_ON_ERROR), 'occurred_at' => now(),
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
            $assignee = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')->join('users as u', 'u.id', '=', 'ur.user_id')
                ->where('ur.user_id', (int) $data['assignee_user_id'])->where('ur.status', 'active')->whereNull('u.deleted_at')
                ->where('ur.institution_id', (int) $alert->institution_id)
                ->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR', 'ACCOUNTS', 'HR', 'HOSTEL_SUPERINTENDENT', 'WARDEN', 'MESS_INCHARGE', 'TRANSPORT_INCHARGE'])
                ->first(['u.id', 'r.code']);
            abort_unless($assignee, 422, 'The selected assignee must have an active eligible role in this institution.');
            DB::table('tagore_operational_alerts')->where('id', $alertId)->update(['assigned_to' => $assignee->id, 'updated_at' => now()]);
            DB::table('tagore_operational_alert_events')->insert([
                'alert_id' => $alertId, 'actor_user_id' => $request->user()->id, 'event_type' => 'reassigned',
                'payload_json' => json_encode(['previous_assignee_user_id' => $alert->assigned_to, 'assignee_user_id' => (int) $assignee->id, 'assignee_role' => $assignee->code], JSON_THROW_ON_ERROR),
                'occurred_at' => now(),
            ]);
        });

        return back()->with('success', 'Alert assignment updated and recorded in its event history.');
    }

    public function verify(Request $request, int $instanceId)
    {
        $data = $request->validate(['passed' => ['required', 'boolean'], 'notes' => ['nullable', 'string', 'max:2000']]);
        $roles = $this->roles($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);
        $instance = DB::table('tagore_operational_audit_instances')->where('id', $instanceId)->first();
        abort_unless($instance, 404);
        abort_unless(in_array((int) $instance->institution_id, $this->institutionIds($request, $roles), true), 403);

        app(OperationalAuditService::class)->verify($instanceId, (int) $request->user()->id, (bool) $data['passed'], $data['notes'] ?? null);
        return back()->with('success', 'Independent audit verification recorded.');
    }

    private function roles(Request $request)
    {
        return DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $request->user()->id)->where('ur.status', 'active')
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', now()->toDateString()))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', now()->toDateString()))
            ->pluck('r.code')->map(fn ($code) => strtoupper($code));
    }

    private function institutionIds(Request $request, $roles): array
    {
        if ($roles->contains('OWNER')) {
            return DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
        }

        return DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $request->user()->id)->where('ur.status', 'active')
            ->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR'])->whereNotNull('ur.institution_id')
            ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
