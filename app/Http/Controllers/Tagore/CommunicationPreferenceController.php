<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CommunicationPreferenceController extends Controller
{
    public function index(Request $request): View
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($institutionIds !== [], 403, 'No active institution is linked to this account.');

        $institutions = DB::table('tagore_institutions')
            ->whereIn('id', $institutionIds)->where('status', 'active')->whereNull('deleted_at')
            ->orderBy('display_name')->get(['id', 'display_name']);
        $preferences = DB::table('tagore_communication_preferences')
            ->where('user_id', $request->user()->id)
            ->whereIn('institution_id', $institutionIds)
            ->where('purpose', 'marketing')
            ->get()->keyBy(fn ($row) => $row->institution_id.':'.$row->channel);

        return view('tagore.communication.preferences', compact('institutions', 'preferences'));
    }

    public function update(Request $request)
    {
        [, $institutionIds] = $this->context($request);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'channel' => ['required', 'in:email,sms,whatsapp,push'],
            'consent' => ['required', 'boolean'],
        ]);
        $institutionId = (int) $data['institution_id'];
        abort_unless(in_array($institutionId, $institutionIds, true), 403);

        $userId = (int) $request->user()->id;
        $channel = $data['channel'];
        $newStatus = $request->boolean('consent') ? 'opted_in' : 'opted_out';

        DB::transaction(function () use ($institutionId, $userId, $channel, $newStatus): void {
            $current = DB::table('tagore_communication_preferences')
                ->where('institution_id', $institutionId)->where('user_id', $userId)
                ->where('channel', $channel)->where('purpose', 'marketing')->lockForUpdate()->first();
            $oldStatus = $current?->status;

            DB::table('tagore_communication_preferences')->updateOrInsert(
                ['institution_id' => $institutionId, 'user_id' => $userId, 'channel' => $channel, 'purpose' => 'marketing'],
                [
                    'status' => $newStatus,
                    'source' => 'self_service',
                    'consent_version' => '2026-12-09',
                    'consented_at' => $newStatus === 'opted_in' ? now() : ($current?->consented_at),
                    'withdrawn_at' => $newStatus === 'opted_out' ? now() : null,
                    'created_at' => $current?->created_at ?: now(),
                    'updated_at' => now(),
                ]
            );

            DB::table('tagore_communication_preference_events')->insert([
                'institution_id' => $institutionId,
                'user_id' => $userId,
                'channel' => $channel,
                'purpose' => 'marketing',
                'old_status' => $oldStatus,
                'new_status' => $newStatus,
                'source' => 'self_service',
                'actor_id' => $userId,
                'created_at' => now(),
            ]);
        });

        return back()->with('success', $newStatus === 'opted_in'
            ? 'Your marketing communication consent has been recorded.'
            : 'Your marketing communication preference has been withdrawn.');
    }

    private function context(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $roles = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();

        if ($roles->contains('OWNER')) {
            $ids = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
        } else {
            $ids = DB::table('tagore_user_roles')->where('user_id', $userId)->where('status', 'active')
                ->whereNotNull('institution_id')
                ->where(fn ($q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', today()))
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
                ->pluck('institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

            if ($roles->contains('PARENT')) {
                $schoolIds = DB::table('tagore_parent_students as ps')
                    ->join('users as child', 'child.id', '=', 'ps.student_id')
                    ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')
                    ->whereNull('child.deleted_at')->pluck('child.school_id')->unique();
                $ids = array_merge($ids, DB::table('tagore_institutions')->whereIn('school_id', $schoolIds)
                    ->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all());
            }
            if ($roles->contains('STUDENT')) {
                $ids = array_merge($ids, DB::table('tagore_institutions')->where('school_id', $request->user()->school_id)
                    ->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all());
            }
        }

        return [$roles, array_values(array_unique($ids))];
    }
}
