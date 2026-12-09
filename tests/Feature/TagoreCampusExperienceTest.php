<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreCampusExperienceTest extends TestCase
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
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $year = DB::table('academic_years')->where('school_id', $institution->school_id)
            ->where('status', 1)->whereNull('deleted_at')->orderByDesc('id')->firstOrFail();
        $standardId = (int) DB::table('standards')->where('school_id', $institution->school_id)->orderBy('id')->value('id');
        $sectionId = (int) DB::table('sections')->where('school_id', $institution->school_id)->orderBy('id')->value('id');
        $this->assertGreaterThan(0, $standardId);
        $this->assertGreaterThan(0, $sectionId);

        $teacherRoleId = (int) DB::table('tagore_roles')->where('code', 'TEACHER')->value('id');
        $parentRoleId = (int) DB::table('tagore_roles')->where('code', 'PARENT')->value('id');
        DB::table('tagore_user_roles')->insertOrIgnore([
            'user_id' => $teacher->id, 'role_id' => $teacherRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $parent = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 7,
            'name' => 'Campus Experience Parent '.Str::uuid(),
        ]);
        $student = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6,
            'name' => 'Campus Experience Student '.Str::uuid(),
        ]);
        DB::table('tagore_user_roles')->insert([
            'user_id' => $parent->id, 'role_id' => $parentRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_parent_students')->insert([
            'parent_user_id' => $parent->id, 'student_id' => $student->id, 'relationship' => 'parent',
            'is_primary' => true, 'is_guardian' => true, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $classId = DB::table('standards_link')->insertGetId([
            'school_id' => $institution->school_id, 'academic_year_id' => $year->id,
            'class_teacher_id' => $teacher->id, 'standard_id' => $standardId, 'section_id' => $sectionId,
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('student_academics')->insert([
            'school_id' => $institution->school_id, 'academic_year_id' => $year->id,
            'user_id' => $student->id, 'standardLink_id' => $classId,
            'roll_number' => 'CAMPUS-'.$student->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$owner, $teacher, $parent, $student, $institution, $year, $classId];
    }

    public function test_parent_books_a_single_ptm_slot_for_a_linked_child_and_duplicate_booking_is_rejected(): void
    {
        [$owner, $teacher, $parent, $student, $institution, $year, $classId] = $this->fixture();
        $start = now()->addDays(2)->setTime(9, 0, 0);
        $end = $start->copy()->addHour();

        $this->actingAs($teacher)->post(route('tagore.meetings.store'), [
            'institution_id' => $institution->id,
            'academic_year_id' => $year->id,
            'standard_link_id' => $classId,
            'teacher_id' => $teacher->id,
            'title' => 'Term progress conference',
            'agenda' => 'Review learning progress and attendance.',
            'location' => 'Campus room 2',
            'starts_at' => $start->toDateTimeString(),
            'ends_at' => $end->toDateTimeString(),
            'slot_minutes' => 10,
        ])->assertRedirect()->assertSessionHas('success');

        $meeting = DB::table('tagore_parent_teacher_meetings')->where('institution_id', $institution->id)->firstOrFail();
        $slots = DB::table('tagore_parent_teacher_meeting_slots')->where('meeting_id', $meeting->id)->orderBy('starts_at')->get();
        $this->assertCount(6, $slots);

        $this->actingAs($parent)->get(route('tagore.meetings.index'))->assertOk()->assertSee('Term progress conference');
        $this->actingAs($parent)->post(route('tagore.meetings.book', $slots[0]->id), [
            'student_id' => $student->id, 'parent_notes' => 'Please discuss mathematics progress.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('tagore_parent_teacher_meeting_bookings', [
            'meeting_id' => $meeting->id, 'slot_id' => $slots[0]->id,
            'parent_user_id' => $parent->id, 'student_id' => $student->id, 'status' => 'booked',
        ]);

        $bookingId = (int) DB::table('tagore_parent_teacher_meeting_bookings')
            ->where('meeting_id', $meeting->id)->where('student_id', $student->id)->value('id');
        $this->actingAs($parent)->patch(route('tagore.meetings.cancel', $bookingId))->assertRedirect();
        $this->actingAs($parent)->post(route('tagore.meetings.book', $slots[1]->id), [
            'student_id' => $student->id,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_parent_teacher_meeting_bookings', [
            'id' => $bookingId, 'slot_id' => $slots[1]->id, 'status' => 'booked',
        ]);
        $this->actingAs($parent)->post(route('tagore.meetings.book', $slots[2]->id), [
            'student_id' => $student->id,
        ])->assertStatus(409);
    }

    public function test_parent_cannot_book_ptm_for_an_unlinked_student_or_another_class(): void
    {
        [, $teacher, $parent, $student, $institution, $year, $classId] = $this->fixture();
        $unlinked = User::factory()->create(['school_id' => $institution->school_id, 'usergroup_id' => 6]);
        $start = now()->addDays(3)->setTime(9, 0, 0);
        $this->actingAs($teacher)->post(route('tagore.meetings.store'), [
            'institution_id' => $institution->id, 'academic_year_id' => $year->id,
            'standard_link_id' => $classId, 'teacher_id' => $teacher->id, 'title' => 'Parent meeting',
            'starts_at' => $start->toDateTimeString(), 'ends_at' => $start->copy()->addHour()->toDateTimeString(),
            'slot_minutes' => 10,
        ])->assertRedirect();
        $slotId = (int) DB::table('tagore_parent_teacher_meeting_slots')->orderByDesc('id')->value('id');

        $this->actingAs($parent)->post(route('tagore.meetings.book', $slotId), [
            'student_id' => $unlinked->id,
        ])->assertForbidden();
        $this->assertDatabaseMissing('tagore_parent_teacher_meeting_bookings', ['student_id' => $unlinked->id]);
    }

    public function test_knowledge_retrieval_respects_audience_institution_and_redacts_pii(): void
    {
        [$owner, $teacher, $parent, $student, $institution] = $this->fixture();
        foreach ([
            ['Public fee policy', 'public', 'Annual fee policy: the first instalment is due in April.'],
            ['Staff annual leave policy', 'staff', 'Annual leave requests must be approved by the Principal.'],
            ['Leadership annual budget', 'leadership', 'Annual budget approvals are restricted to leadership.'],
        ] as [$title, $audience, $body]) {
            DB::table('tagore_ai_knowledge_documents')->insert([
                'institution_id' => $institution->id, 'title' => $title, 'category' => 'policy',
                'audience' => $audience, 'body' => $body, 'version' => 1, 'status' => 'published',
                'created_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $this->actingAs($teacher)->get(route('tagore.knowledge.index', [
            'institution_id' => $institution->id, 'q' => 'annual',
        ]))->assertOk()->assertSee('Public fee policy')->assertSee('Staff annual leave policy')
            ->assertDontSee('Leadership annual budget');

        $this->actingAs($parent)->get(route('tagore.knowledge.index', [
            'institution_id' => $institution->id, 'q' => 'annual',
        ]))->assertOk()->assertSee('Public fee policy')->assertDontSee('Staff annual leave policy')
            ->assertDontSee('Leadership annual budget');

        $leadershipId = (int) DB::table('tagore_ai_knowledge_documents')->where('institution_id', $institution->id)->where('audience', 'leadership')->value('id');
        $this->actingAs($teacher)->get(route('tagore.knowledge.show', $leadershipId))->assertForbidden();

        $this->actingAs($owner)->post(route('tagore.knowledge.store'), [
            'institution_id' => $institution->id, 'title' => 'Contact list',
            'category' => 'policy', 'audience' => 'public',
            'body' => 'Contact the school office at 9876543210 for this policy.',
        ])->assertSessionHasErrors('body');

        $audit = DB::table('tagore_ai_query_audits')->where('institution_id', $institution->id)->first();
        $this->assertNotNull($audit);
        $this->assertSame(64, strlen($audit->query_hash));
        $this->assertDatabaseMissing('tagore_ai_query_audits', ['query_hash' => 'annual policy']);
    }

    public function test_single_use_attendance_pass_marks_present_and_rejects_replay(): void
    {
        [, $teacher, $parent, $student, $institution] = $this->fixture();
        $this->actingAs($parent)->post(route('tagore.attendance.qr.issue'), [
            'student_id' => $student->id,
        ])->assertRedirect()->assertSessionHas('attendance_qr_token');
        $token = session('attendance_qr_token');
        $this->assertNotEmpty($token);

        $this->actingAs($teacher)->post(route('tagore.attendance.qr.scan'), [
            'token' => $token, 'session' => 'forenoon',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('attendances', [
            'school_id' => $institution->school_id, 'user_id' => $student->id,
            'session' => 'forenoon', 'status' => 1,
        ]);
        $this->assertTrue(DB::table('tagore_attendance_qr_tokens')->where('student_id', $student->id)->whereNotNull('consumed_at')->exists());

        $this->actingAs($teacher)->post(route('tagore.attendance.qr.scan'), [
            'token' => $token, 'session' => 'forenoon',
        ])->assertStatus(409);
    }

    public function test_parent_cannot_issue_attendance_pass_for_an_unlinked_student(): void
    {
        [, , $parent, , $institution] = $this->fixture();
        $unlinked = User::factory()->create(['school_id' => $institution->school_id, 'usergroup_id' => 6]);
        $this->actingAs($parent)->post(route('tagore.attendance.qr.issue'), [
            'student_id' => $unlinked->id,
        ])->assertForbidden();
        $this->assertDatabaseMissing('tagore_attendance_qr_tokens', ['student_id' => $unlinked->id]);
    }
}
