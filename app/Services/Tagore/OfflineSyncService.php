<?php

namespace App\Services\Tagore;

use App\Models\Attendance;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class OfflineSyncService
{
    public function registerDevice(User $user, array $data): array
    {
        $device = DB::table('tagore_sync_devices')->updateOrInsert(
            ['device_uuid' => $data['device_uuid']],
            [
                'user_id' => $user->id,
                'school_id' => $user->school_id,
                'platform' => $data['platform'] ?? 'windows',
                'app_version' => $data['app_version'] ?? null,
                'last_seen_at' => now(),
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );

        $deviceRow = DB::table('tagore_sync_devices')->where('device_uuid', $data['device_uuid'])->first();
        DB::table('tagore_sync_cursors')->insertOrIgnore([
            'device_id' => $deviceRow->id,
            'last_server_change_id' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return ['device_id' => $deviceRow->id, 'device_uuid' => $deviceRow->device_uuid];
    }

    public function bootstrap(User $user, string $deviceUuid): array
    {
        $device = DB::table('tagore_sync_devices')
            ->where('device_uuid', $deviceUuid)
            ->where('user_id', $user->id)
            ->first();

        abort_unless($device, 403);

        $academicYear = DB::table('academic_years')
            ->where('school_id', $user->school_id)
            ->where('status', 1)->whereNull('deleted_at')
            ->orderByDesc('id')
            ->first();

        $links = DB::table('class_teacher_links')
            ->where('school_id', $user->school_id)
            ->when($academicYear, fn ($q) => $q->where('academic_year_id', $academicYear->id))
            ->where('teacher_id', $user->id)
            ->get();

        $classTeacherLinks = DB::table('standards_link')
            ->where('school_id', $user->school_id)
            ->when($academicYear, fn ($q) => $q->where('academic_year_id', $academicYear->id))
            ->where('class_teacher_id', $user->id)->where('status', 1)->whereNull('deleted_at')
            ->get(['id as standardLink_id', 'school_id', 'academic_year_id', 'class_teacher_id']);
        $links = $links->merge($classTeacherLinks)->unique('standardLink_id')->values();
        $standardLinkIds = $links->pluck('standardLink_id')->filter()->unique()->values();

        $students = DB::table('student_academics as sa')
            ->join('users as u', 'u.id', '=', 'sa.user_id')
            ->where('sa.school_id', $user->school_id)
            ->when($academicYear, fn ($q) => $q->where('sa.academic_year_id', $academicYear->id))
            ->whereIn('sa.standardLink_id', $standardLinkIds->all())
            ->where('u.status', 'active')
            ->select('u.id', 'u.name', 'u.email', 'sa.standardLink_id', 'sa.roll_number')
            ->orderBy('sa.standardLink_id')
            ->orderBy('sa.roll_number')
            ->get();

        $today = now()->toDateString();
        $attendance = Attendance::where('school_id', $user->school_id)
            ->when($academicYear, fn ($q) => $q->where('academic_year_id', $academicYear->id))
            ->whereDate('date', $today)
            ->whereIn('user_id', $students->pluck('id'))
            ->get(['id', 'user_id', 'standardLink_id', 'date', 'session', 'status', 'remarks', 'updated_at'])
            ->values();

        DB::table('tagore_sync_devices')->where('id', $device->id)->update(['last_seen_at' => now(), 'updated_at' => now()]);

        return [
            'server_time' => now()->toIso8601String(),
            'academic_year' => $academicYear,
            'teacher' => ['id' => $user->id, 'name' => $user->name, 'school_id' => $user->school_id],
            'classes' => $links,
            'students' => $students,
            'today_attendance' => $attendance,
        ];
    }

    public function push(User $user, string $deviceUuid, array $changes): array
    {
        $device = DB::table('tagore_sync_devices')->where('device_uuid', $deviceUuid)
            ->where('user_id', $user->id)->first();
        abort_unless($device, 403);

        $results = [];
        foreach ($changes as $change) {
            $existing = DB::table('tagore_sync_changes')->where('client_change_id', $change['client_change_id'])->first();
            if ($existing) {
                abort_unless((int) $existing->user_id === (int) $user->id && (int) $existing->device_id === (int) $device->id, 409);
                $conflictId = DB::table('tagore_sync_conflicts')->where('sync_change_id', $existing->id)->value('id');
                $results[] = [
                    'client_change_id' => $change['client_change_id'],
                    'status' => $existing->status,
                    'server_change_id' => $existing->id,
                    'conflict_id' => $conflictId,
                ];
                continue;
            }

            try {
                $result = DB::transaction(function () use ($user, $device, $change) {
                    $conflictingAttendance = $this->detectAttendanceConflict($user, $change);
                    if (!$conflictingAttendance) {
                        $this->applyChange($user, $change);
                    }

                    $status = $conflictingAttendance ? 'conflict' : 'applied';
                    $changeId = DB::table('tagore_sync_changes')->insertGetId([
                        'user_id' => $user->id,
                        'school_id' => $user->school_id,
                        'device_id' => $device->id,
                        'client_change_id' => $change['client_change_id'],
                        'entity' => $change['entity'],
                        'operation' => $change['operation'],
                        'entity_id' => $change['entity_id'] ?? ($conflictingAttendance->id ?? null),
                        'payload' => json_encode($change['payload'], JSON_THROW_ON_ERROR),
                        'status' => $status,
                        'error_message' => $conflictingAttendance ? 'Server attendance changed after the client base version. Resolve the conflict before applying this change.' : null,
                        'client_occurred_at' => $change['occurred_at'] ?? null,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    $conflictId = null;
                    if ($conflictingAttendance) {
                        $conflictId = DB::table('tagore_sync_conflicts')->insertGetId([
                            'sync_change_id' => $changeId,
                            'user_id' => $user->id,
                            'device_id' => $device->id,
                            'entity' => $change['entity'],
                            'entity_id' => $conflictingAttendance->id,
                            'client_payload' => json_encode($change['payload'], JSON_THROW_ON_ERROR),
                            'server_snapshot' => json_encode([
                                'id' => $conflictingAttendance->id,
                                'status' => (int) $conflictingAttendance->status,
                                'remarks' => $conflictingAttendance->remarks,
                                'reason_id' => $conflictingAttendance->reason_id,
                                'updated_at' => optional($conflictingAttendance->updated_at)->toDateTimeString(),
                            ], JSON_THROW_ON_ERROR),
                            'status' => 'pending',
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }

                    return ['status' => $status, 'server_change_id' => $changeId, 'conflict_id' => $conflictId];
                }, 3);

                $results[] = ['client_change_id' => $change['client_change_id']] + $result;
            } catch (\Throwable $e) {
                $id = DB::table('tagore_sync_changes')->insertGetId([
                    'user_id' => $user->id,
                    'school_id' => $user->school_id,
                    'device_id' => $device->id,
                    'client_change_id' => $change['client_change_id'],
                    'entity' => $change['entity'],
                    'operation' => $change['operation'],
                    'entity_id' => $change['entity_id'] ?? null,
                    'payload' => json_encode($change['payload'], JSON_THROW_ON_ERROR),
                    'status' => 'failed',
                    'error_message' => Str::limit($e->getMessage(), 1000),
                    'client_occurred_at' => $change['occurred_at'] ?? null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $results[] = [
                    'client_change_id' => $change['client_change_id'],
                    'status' => 'failed',
                    'server_change_id' => $id,
                    'error' => Str::limit($e->getMessage(), 300),
                ];
            }
        }

        DB::table('tagore_sync_devices')->where('id', $device->id)->update(['last_seen_at' => now(), 'updated_at' => now()]);
        return $results;
    }

    public function conflicts(User $user, string $deviceUuid): array
    {
        $device = DB::table('tagore_sync_devices')->where('device_uuid', $deviceUuid)
            ->where('user_id', $user->id)->first();
        abort_unless($device, 403);

        return DB::table('tagore_sync_conflicts as c')
            ->join('tagore_sync_changes as s', 's.id', '=', 'c.sync_change_id')
            ->where('c.user_id', $user->id)->where('c.device_id', $device->id)->where('c.status', 'pending')
            ->orderBy('c.created_at')
            ->get(['c.id', 'c.entity', 'c.entity_id', 'c.client_payload', 'c.server_snapshot', 'c.created_at', 's.client_change_id'])
            ->map(fn ($row) => [
                'conflict_id' => (int) $row->id,
                'client_change_id' => $row->client_change_id,
                'entity' => $row->entity,
                'entity_id' => $row->entity_id,
                'client_payload' => json_decode($row->client_payload, true),
                'server_snapshot' => json_decode($row->server_snapshot, true),
                'created_at' => $row->created_at,
            ])->all();
    }

    public function resolveConflict(User $user, string $deviceUuid, string $clientChangeId, string $resolution): array
    {
        $device = DB::table('tagore_sync_devices')->where('device_uuid', $deviceUuid)
            ->where('user_id', $user->id)->first();
        abort_unless($device, 403);
        abort_unless(in_array($resolution, ['keep_server', 'use_client'], true), 422);

        return DB::transaction(function () use ($user, $device, $clientChangeId, $resolution) {
            $conflict = DB::table('tagore_sync_conflicts as c')
                ->join('tagore_sync_changes as s', 's.id', '=', 'c.sync_change_id')
                ->where('c.user_id', $user->id)->where('c.device_id', $device->id)
                ->where('s.client_change_id', $clientChangeId)
                ->lockForUpdate()
                ->first(['c.*', 's.id as change_id']);

            abort_unless($conflict && $conflict->status === 'pending', 404);
            if ($resolution === 'use_client') {
                $payload = json_decode($conflict->client_payload, true);
                $snapshot = json_decode($conflict->server_snapshot, true);
                $current = $this->findAttendance($user, $payload);
                abort_unless(
                    $current && (string) $current->updated_at === (string) ($snapshot['updated_at'] ?? ''),
                    409,
                    'Server attendance changed again after this conflict was detected. Refresh and reconcile the latest version.'
                );
                $this->applyChange($user, [
                    'entity' => $conflict->entity,
                    'operation' => 'upsert',
                    'payload' => $payload,
                ]);
                $syncStatus = 'applied';
            } else {
                $syncStatus = 'kept_server';
            }

            DB::table('tagore_sync_conflicts')->where('id', $conflict->id)->update([
                'status' => 'resolved',
                'resolution' => $resolution,
                'resolved_by' => $user->id,
                'resolved_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tagore_sync_changes')->where('id', $conflict->change_id)->update([
                'status' => $syncStatus,
                'error_message' => null,
                'updated_at' => now(),
            ]);

            return ['client_change_id' => $clientChangeId, 'status' => $syncStatus, 'resolution' => $resolution];
        }, 3);
    }

    private function findAttendance(User $user, array $payload): ?Attendance
    {
        $student = DB::table('student_academics')->where('school_id', $user->school_id)
            ->where('user_id', $payload['student_id'] ?? 0)
            ->where('standardLink_id', $payload['standard_link_id'] ?? 0)
            ->whereNull('deleted_at')->first();
        if (!$student) return null;

        return Attendance::query()->where('school_id', $user->school_id)
            ->where('academic_year_id', $student->academic_year_id)
            ->where('standardLink_id', $payload['standard_link_id'])
            ->where('user_id', $payload['student_id'])
            ->whereDate('date', $payload['date'])
            ->where('session', $payload['session'])->first();
    }

    private function detectAttendanceConflict(User $user, array $change): ?Attendance
    {
        if (($change['entity'] ?? null) !== 'attendance' || ($change['operation'] ?? null) !== 'upsert'
            || empty($change['base_updated_at']) || !is_array($change['payload'] ?? null)) {
            return null;
        }
        try {
            $baseVersion = Carbon::parse($change['base_updated_at']);
        } catch (\Throwable $e) {
            throw ValidationException::withMessages(['base_updated_at' => 'A valid server version timestamp is required.']);
        }
        $current = $this->findAttendance($user, $change['payload']);
        if (!$current || !$current->updated_at) return null;
        return Carbon::parse($current->updated_at)->gt($baseVersion) ? $current : null;
    }

    private function applyChange(User $user, array $change): void
    {
        if (($change['entity'] ?? '') !== 'attendance' || ($change['operation'] ?? '') !== 'upsert') {
            throw ValidationException::withMessages(['entity' => 'Only attendance upserts are currently enabled for offline sync.']);
        }

        $payload = $change['payload'];
        foreach (['student_id', 'standard_link_id', 'date', 'session', 'status'] as $key) {
            if (!array_key_exists($key, $payload)) {
                throw ValidationException::withMessages([$key => 'Required for attendance sync.']);
            }
        }

        abort_unless(in_array((int) $user->usergroup_id, [5, 3, 4, 2], true), 403);

        $classTeacher = DB::table('standards_link')->where('id', $payload['standard_link_id'])
            ->where('school_id', $user->school_id)->where('class_teacher_id', $user->id)->exists();
        $subjectTeacher = DB::table('class_teacher_links')->where('school_id', $user->school_id)
            ->where('teacher_id', $user->id)->where('standardLink_id', $payload['standard_link_id'])
            ->when(isset($payload['subject_id']), fn ($q) => $q->where('subject_id', $payload['subject_id']))
            ->exists();
        abort_unless($classTeacher || $subjectTeacher, 403);

        $student = DB::table('student_academics')
            ->where('school_id', $user->school_id)
            ->where('user_id', $payload['student_id'])
            ->where('standardLink_id', $payload['standard_link_id'])
            ->first();
        abort_unless($student, 403);

        $academicYearId = $student->academic_year_id;
        $attendance = Attendance::where('school_id', $user->school_id)
            ->where('academic_year_id', $academicYearId)
            ->where('standardLink_id', $payload['standard_link_id'])
            ->where('user_id', $payload['student_id'])
            ->whereDate('date', $payload['date'])
            ->where('session', $payload['session'])
            ->first();

        if (!$attendance) {
            $attendance = new Attendance();
            $attendance->school_id = $user->school_id;
            $attendance->academic_year_id = $academicYearId;
            $attendance->standardLink_id = $payload['standard_link_id'];
            $attendance->user_id = $payload['student_id'];
            $attendance->date = $payload['date'];
            $attendance->session = $payload['session'];
        }

        $attendance->fill([
            'status' => (int) $payload['status'],
            'reason_id' => $payload['reason_id'] ?? null,
            'remarks' => $payload['remarks'] ?? null,
            'recorded_by' => $user->id,
        ]);
        $attendance->save();
    }
}