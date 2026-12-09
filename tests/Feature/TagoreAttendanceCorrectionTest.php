<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreAttendanceCorrectionTest extends TestCase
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
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $academicYearId = (int) DB::table('academic_years')->where('school_id', $institution->school_id)
            ->where('status', 1)->whereNull('deleted_at')->value('id');
        $this->assertGreaterThan(0, $academicYearId);

        $parent = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 7,
            'name' => 'QA Attendance Parent',
        ]);
        $student = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'QA Attendance Student',
        ]);
        $parentRoleId = (int) DB::table('tagore_roles')->where('code', 'PARENT')->value('id');
        DB::table('tagore_user_roles')->insert([
            'user_id' => $parent->id, 'role_id' => $parentRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_parent_students')->insert([
            'parent_user_id' => $parent->id, 'student_id' => $student->id, 'relationship' => 'parent',
            'is_primary' => true, 'is_guardian' => true, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $attendanceId = DB::table('attendances')->insertGetId([
            'school_id' => $institution->school_id,
            'academic_year_id' => $academicYearId,
            'standardLink_id' => null,
            'user_id' => $student->id,
            'date' => now()->subDay(),
            'session' => 'forenoon',
            'status' => 0,
            'reason_id' => null,
            'remarks' => 'Marked absent by register',
            'recorded_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, $institution, $parent, $student, $attendanceId];
    }

    public function test_parent_request_requires_approval_and_approved_correction_updates_attendance_and_notifies_family(): void
    {
        [$owner, $institution, $parent, $student, $attendanceId] = $this->fixture();
        $payload = [
            'attendance_id' => $attendanceId,
            'requested_status' => 1,
            'requested_remarks' => 'Parent supplied the signed leave note.',
        ];

        $this->actingAs($parent)->post(route('tagore.attendance.corrections.store'), $payload)
            ->assertRedirect()->assertSessionHas('success');
        $correction = DB::table('tagore_attendance_correction_requests')->where('attendance_id', $attendanceId)->firstOrFail();
        $this->assertSame('pending', $correction->status);
        $this->assertSame(0, (int) DB::table('attendances')->where('id', $attendanceId)->value('status'));

        $this->actingAs($parent)->post(route('tagore.attendance.corrections.store'), $payload)->assertStatus(409);

        $this->actingAs($owner)->patch(route('tagore.attendance.corrections.decide', $correction->id), [
            'decision' => 'approved',
            'decision_notes' => 'Verified against the parent submission.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame(1, (int) DB::table('attendances')->where('id', $attendanceId)->value('status'));
        $this->assertSame('Parent supplied the signed leave note.', DB::table('attendances')->where('id', $attendanceId)->value('remarks'));
        $this->assertDatabaseHas('tagore_attendance_correction_requests', [
            'id' => $correction->id, 'status' => 'approved', 'decided_by' => $owner->id,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_type' => User::class,
            'notifiable_id' => $parent->id,
        ]);
    }

    public function test_parent_cannot_request_correction_for_an_unlinked_student(): void
    {
        [$owner, $institution, $parent, $student, $attendanceId] = $this->fixture();
        $unlinkedStudent = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'QA Unlinked Student',
        ]);
        $academicYearId = (int) DB::table('academic_years')->where('school_id', $institution->school_id)->where('status', 1)->value('id');
        $otherAttendanceId = DB::table('attendances')->insertGetId([
            'school_id' => $institution->school_id, 'academic_year_id' => $academicYearId, 'standardLink_id' => null,
            'user_id' => $unlinkedStudent->id, 'date' => now()->subDay(), 'session' => 'forenoon',
            'status' => 0, 'reason_id' => null, 'remarks' => null, 'recorded_by' => $owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($parent)->post(route('tagore.attendance.corrections.store'), [
            'attendance_id' => $otherAttendanceId,
            'requested_status' => 1,
            'requested_remarks' => 'Unauthorised request',
        ])->assertForbidden();
        $this->assertDatabaseMissing('tagore_attendance_correction_requests', ['attendance_id' => $otherAttendanceId]);
    }
}
