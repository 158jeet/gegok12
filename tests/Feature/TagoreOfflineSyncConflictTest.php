<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\OfflineSyncService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreOfflineSyncConflictTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        parent::tearDown();
    }

    private function fixture(): array
    {
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $teacher->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $year = DB::table('academic_years')->where('school_id', $teacher->school_id)
            ->where('status', 1)->whereNull('deleted_at')->orderByDesc('id')->firstOrFail();
        $standardId = (int) DB::table('standards')->where('school_id', $teacher->school_id)->orderBy('id')->value('id');
        $sectionId = (int) DB::table('sections')->where('school_id', $teacher->school_id)->orderBy('id')->value('id');
        $student = User::factory()->create([
            'school_id' => $teacher->school_id, 'usergroup_id' => 6,
            'name' => 'Offline Conflict Student '.Str::uuid(),
        ]);
        $classId = DB::table('standards_link')->insertGetId([
            'school_id' => $teacher->school_id, 'academic_year_id' => $year->id,
            'class_teacher_id' => $teacher->id, 'standard_id' => $standardId, 'section_id' => $sectionId,
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('student_academics')->insert([
            'school_id' => $teacher->school_id, 'academic_year_id' => $year->id,
            'user_id' => $student->id, 'standardLink_id' => $classId,
            'roll_number' => 'SYNC-'.$student->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $attendanceId = DB::table('attendances')->insertGetId([
            'school_id' => $teacher->school_id, 'academic_year_id' => $year->id,
            'standardLink_id' => $classId, 'user_id' => $student->id,
            'date' => now(), 'session' => 'forenoon', 'status' => 1,
            'reason_id' => null, 'remarks' => 'Server register present',
            'recorded_by' => $teacher->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $deviceUuid = 'sync-'.Str::uuid();
        $service = app(OfflineSyncService::class);
        $service->registerDevice($teacher, ['device_uuid' => $deviceUuid, 'platform' => 'windows']);
        return [$service, $teacher, $student, $classId, $attendanceId, $deviceUuid];
    }

    private function change(User $student, int $classId, int $attendanceId): array
    {
        return [
            'client_change_id' => 'change-'.Str::uuid(),
            'entity' => 'attendance',
            'operation' => 'upsert',
            'entity_id' => $attendanceId,
            'base_updated_at' => now()->subMinutes(5)->toDateTimeString(),
            'occurred_at' => now()->subMinutes(4)->toDateTimeString(),
            'payload' => [
                'student_id' => $student->id,
                'standard_link_id' => $classId,
                'date' => today()->toDateString(),
                'session' => 'forenoon',
                'status' => 0,
                'remarks' => 'Offline correction from teacher device',
            ],
        ];
    }

    public function test_server_version_conflict_is_preserved_and_can_keep_server_value(): void
    {
        [$service, $teacher, $student, $classId, $attendanceId, $deviceUuid] = $this->fixture();
        $change = $this->change($student, $classId, $attendanceId);

        $result = $service->push($teacher, $deviceUuid, [$change]);
        $this->assertSame('conflict', $result[0]['status']);
        $this->assertSame(1, (int) DB::table('attendances')->where('id', $attendanceId)->value('status'));
        $this->assertDatabaseHas('tagore_sync_conflicts', [
            'sync_change_id' => $result[0]['server_change_id'], 'status' => 'pending',
        ]);

        $pending = $service->conflicts($teacher, $deviceUuid);
        $this->assertCount(1, $pending);
        $this->assertSame($change['client_change_id'], $pending[0]['client_change_id']);

        $resolved = $service->resolveConflict($teacher, $deviceUuid, $change['client_change_id'], 'keep_server');
        $this->assertSame('kept_server', $resolved['status']);
        $this->assertSame(1, (int) DB::table('attendances')->where('id', $attendanceId)->value('status'));
        $this->assertDatabaseHas('tagore_sync_conflicts', [
            'sync_change_id' => $result[0]['server_change_id'], 'status' => 'resolved', 'resolution' => 'keep_server',
        ]);
    }

    public function test_teacher_can_choose_client_version_only_if_server_has_not_changed_again(): void
    {
        [$service, $teacher, $student, $classId, $attendanceId, $deviceUuid] = $this->fixture();
        $change = $this->change($student, $classId, $attendanceId);
        $result = $service->push($teacher, $deviceUuid, [$change]);
        $this->assertSame('conflict', $result[0]['status']);

        $resolved = $service->resolveConflict($teacher, $deviceUuid, $change['client_change_id'], 'use_client');
        $this->assertSame('applied', $resolved['status']);
        $this->assertSame(0, (int) DB::table('attendances')->where('id', $attendanceId)->value('status'));
        $this->assertSame('Offline correction from teacher device', DB::table('attendances')->where('id', $attendanceId)->value('remarks'));
    }

    public function test_client_resolution_is_blocked_if_server_record_changes_after_conflict_snapshot(): void
    {
        [$service, $teacher, $student, $classId, $attendanceId, $deviceUuid] = $this->fixture();
        $change = $this->change($student, $classId, $attendanceId);
        $result = $service->push($teacher, $deviceUuid, [$change]);
        $this->assertSame('conflict', $result[0]['status']);

        DB::table('attendances')->where('id', $attendanceId)->update([
            'remarks' => 'A newer office correction', 'updated_at' => now()->addMinute(),
        ]);
        try {
            $service->resolveConflict($teacher, $deviceUuid, $change['client_change_id'], 'use_client');
            $this->fail('Expected a second server-side change to block the stale client overwrite.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(409, $exception->getStatusCode());
        }
        $this->assertSame(1, (int) DB::table('attendances')->where('id', $attendanceId)->value('status'));
        $this->assertDatabaseHas('tagore_sync_conflicts', [
            'sync_change_id' => $result[0]['server_change_id'], 'status' => 'pending',
        ]);
    }
}
