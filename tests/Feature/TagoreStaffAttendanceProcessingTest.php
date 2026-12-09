<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreStaffAttendanceProcessingTest extends TestCase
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

    private function punch(User $owner, object $institution, User $employee, string $at, string $direction): void
    {
        $device = DB::table('tagore_device_integrations')->where('institution_id', $institution->id)->first();
        if (!$device) {
            $deviceId = DB::table('tagore_device_integrations')->insertGetId([
                'institution_id' => $institution->id, 'device_code' => 'QA-BIO-'.Str::upper(Str::random(8)),
                'device_name' => 'QA biometric clock', 'device_type' => 'biometric',
                'secret_encrypted' => 'encrypted-test-secret', 'secret_hash' => hash('sha256', 'test-secret'),
                'status' => 'active', 'created_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } else {
            $deviceId = $device->id;
        }
        $eventId = DB::table('tagore_device_ingestion_events')->insertGetId([
            'device_id' => $deviceId, 'event_key' => 'qa-'.Str::uuid(), 'event_type' => 'biometric_punch',
            'payload_hash' => hash('sha256', Str::uuid()), 'payload_json' => json_encode(['qa' => true]),
            'status' => 'accepted', 'processed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_device_biometric_punches')->insert([
            'institution_id' => $institution->id, 'device_id' => $deviceId, 'event_id' => $eventId,
            'employee_code' => 'EMP-'.$employee->id, 'punched_at' => $at, 'direction' => $direction,
            'mapped_user_id' => $employee->id, 'status' => 'reconciled',
            'reconciled_by' => $owner->id, 'reconciled_at' => now(),
            'reconciliation_note' => 'QA verified mapping', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_reconciled_in_and_out_punches_create_one_staff_day_and_require_approval(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $employee = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 5, 'name' => 'Biometric QA Employee',
        ]);
        $hrRoleId = (int) DB::table('tagore_roles')->where('code', 'HR')->value('id');
        DB::table('tagore_user_roles')->insert([
            'user_id' => $employee->id, 'role_id' => $hrRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $date = today()->toDateString();
        $this->punch($owner, $institution, $employee, $date.' 08:00:00', 'in');
        $this->punch($owner, $institution, $employee, $date.' 16:00:00', 'out');
        $this->actingAs($owner)->post(route('tagore.device-integrations.attendance.prepare'), [
            'institution_id' => $institution->id, 'attendance_date' => $date,
        ])->assertRedirect();

        $this->actingAs($owner)->post(route('tagore.device-integrations.attendance.process'), [
            'institution_id' => $institution->id, 'attendance_date' => $date,
        ])->assertRedirect()->assertSessionHas('success');

        $record = DB::table('tagore_employee_attendance')->where('institution_id', $institution->id)
            ->where('employee_id', $employee->id)->whereDate('attendance_date', $date)->firstOrFail();
        $this->assertSame('present', $record->status);
        $this->assertSame(480, (int) $record->work_minutes);
        $this->assertNull($record->approved_at);
        $this->assertSame(2, DB::table('tagore_device_biometric_punches')
            ->where('mapped_user_id', $employee->id)->whereNotNull('attendance_processed_at')->count());

        $this->actingAs($owner)->patch(route('tagore.device-integrations.attendance.approve', $record->id), [
            'decision' => 'present', 'remarks' => 'HR reviewed source punches.',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertNotNull(DB::table('tagore_employee_attendance')->where('id', $record->id)->value('approved_at'));

        $this->actingAs($owner)->post(route('tagore.device-integrations.attendance.process'), [
            'institution_id' => $institution->id, 'attendance_date' => $date,
        ])->assertRedirect();
        $this->assertSame(1, DB::table('tagore_employee_attendance')->where('employee_id', $employee->id)
            ->whereDate('attendance_date', $date)->count());
    }

    public function test_daily_roster_creates_absent_pending_records_for_staff_without_punches(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $employee = User::factory()->create(['school_id' => $institution->school_id, 'usergroup_id' => 5]);
        $teacherRoleId = (int) DB::table('tagore_roles')->where('code', 'TEACHER')->value('id');
        DB::table('tagore_user_roles')->insert([
            'user_id' => $employee->id, 'role_id' => $teacherRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $date = today()->toDateString();

        $payload = ['institution_id' => $institution->id, 'attendance_date' => $date];
        $this->actingAs($owner)->post(route('tagore.device-integrations.attendance.prepare'), $payload)
            ->assertRedirect()->assertSessionHas('success');
        $this->actingAs($owner)->post(route('tagore.device-integrations.attendance.prepare'), $payload)
            ->assertRedirect();

        $this->assertSame(1, DB::table('tagore_employee_attendance')->where('institution_id', $institution->id)
            ->where('employee_id', $employee->id)->whereDate('attendance_date', $date)->count());
        $record = DB::table('tagore_employee_attendance')->where('employee_id', $employee->id)
            ->whereDate('attendance_date', $date)->firstOrFail();
        $this->assertSame('absent', $record->status);
        $this->assertSame('roster', $record->source);
        $this->assertNull($record->approved_at);
    }

    public function test_out_only_biometric_event_does_not_get_misclassified_as_check_in(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $employee = User::factory()->create(['school_id' => $institution->school_id, 'usergroup_id' => 5]);
        $hrRoleId = (int) DB::table('tagore_roles')->where('code', 'HR')->value('id');
        DB::table('tagore_user_roles')->insert([
            'user_id' => $employee->id, 'role_id' => $hrRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $date = today()->toDateString();
        $this->punch($owner, $institution, $employee, $date.' 17:00:00', 'out');
        $this->actingAs($owner)->post(route('tagore.device-integrations.attendance.prepare'), [
            'institution_id' => $institution->id, 'attendance_date' => $date,
        ])->assertRedirect();

        $this->actingAs($owner)->post(route('tagore.device-integrations.attendance.process'), [
            'institution_id' => $institution->id, 'attendance_date' => $date,
        ])->assertRedirect();

        $record = DB::table('tagore_employee_attendance')->where('employee_id', $employee->id)
            ->whereDate('attendance_date', $date)->firstOrFail();
        $this->assertNull($record->check_in_at);
        $this->assertSame($date.' 17:00:00', $record->check_out_at);
        $this->assertSame('partial', $record->status);
    }
}
