<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreHomeworkWorkflowTest extends TestCase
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
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $teacherRoleId = (int) DB::table('tagore_roles')->where('code', 'TEACHER')->value('id');
        $teacherAssignment = DB::table('tagore_user_roles')->where('user_id', $teacher->id)
            ->where('role_id', $teacherRoleId)->where('institution_id', $institution->id)->where('status', 'active')->exists();
        if (!$teacherAssignment) {
            DB::table('tagore_user_roles')->insert([
                'user_id' => $teacher->id, 'role_id' => $teacherRoleId, 'institution_id' => $institution->id,
                'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $academicYearId = (int) DB::table('academic_years')->where('school_id', $institution->school_id)
            ->where('status', 1)->whereNull('deleted_at')->value('id');
        $class = DB::table('standards_link')->where('school_id', $institution->school_id)
            ->where('academic_year_id', $academicYearId)->where('class_teacher_id', $teacher->id)
            ->where('status', 1)->whereNull('deleted_at')->first();
        if (!$class) {
            $standardId = (int) DB::table('standards')->where('school_id', $institution->school_id)->value('id');
            $sectionId = (int) DB::table('sections')->where('school_id', $institution->school_id)->value('id');
            $classId = DB::table('standards_link')->insertGetId([
                'school_id' => $institution->school_id, 'academic_year_id' => $academicYearId,
                'class_teacher_id' => $teacher->id, 'standard_id' => $standardId, 'section_id' => $sectionId,
                'status' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
        } else {
            $classId = (int) $class->id;
        }

        $student = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'QA Homework Student ' . Str::uuid(),
        ]);
        DB::table('student_academics')->insert([
            'school_id' => $institution->school_id,
            'academic_year_id' => $academicYearId,
            'user_id' => $student->id,
            'standardLink_id' => $classId,
            'roll_number' => 'HW-' . $student->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $parent = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 7,
            'name' => 'QA Homework Parent',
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

        return [$owner, $institution, $teacher, $parent, $student, $academicYearId, $classId];
    }

    public function test_homework_approval_submission_grading_feedback_and_reopen_attempts_work_end_to_end(): void
    {
        [$owner, $institution, $teacher, $parent, $student, $academicYearId, $classId] = $this->fixture();
        $this->actingAs($teacher)->post(route('tagore.homework.store'), [
            'institution_id' => $institution->id,
            'academic_year_id' => $academicYearId,
            'standard_link_id' => $classId,
            'description' => 'Write a short science observation report.',
            'date' => today()->toDateString(),
            'submission_date' => today()->addDays(3)->toDateString(),
            'max_marks' => 100,
        ])->assertRedirect()->assertSessionHas('success');

        $homework = DB::table('homeworks')->where('created_by', $teacher->id)
            ->where('description', 'Write a short science observation report.')->firstOrFail();
        $this->assertSame('draft', $homework->status);
        $this->assertDatabaseHas('homework_approvals', ['homework_id' => $homework->id, 'status' => 'pending']);

        $this->actingAs($owner)->patch(route('tagore.homework.decide', $homework->id), [
            'decision' => 'approved',
            'comments' => 'Approved for class distribution.',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('homeworks', ['id' => $homework->id, 'status' => 'publish']);

        $submissionPayload = [
            'student_id' => $student->id,
            'submission_text' => 'The plant grew two centimetres after receiving sunlight.',
        ];
        $this->actingAs($parent)->post(route('tagore.homework.submit', $homework->id), $submissionPayload)
            ->assertRedirect()->assertSessionHas('success');
        $submission = DB::table('student_homework')->where('homework_id', $homework->id)
            ->where('user_id', $student->id)->firstOrFail();
        $this->assertSame('unchecked', $submission->status);
        $this->assertSame('[]', $submission->attachment);

        $this->actingAs($teacher)->patch(route('tagore.homework.grade', $submission->id), [
            'marks_obtained' => 85,
            'feedback' => 'Good observation. Add a conclusion next time.',
        ])->assertRedirect()->assertSessionHas('success');
        $graded = DB::table('student_homework')->where('id', $submission->id)->firstOrFail();
        $this->assertSame('checked', $graded->status);
        $this->assertEquals(85, (float) $graded->marks_obtained);
        $this->assertCount(1, json_decode($graded->grading_history, true));

        $this->actingAs($teacher)->patch(route('tagore.homework.reopen', $submission->id), [
            'reopen_reason' => 'Student submitted a corrected conclusion.',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('student_homework', ['id' => $submission->id, 'status' => 'unchecked']);

        $this->actingAs($parent)->post(route('tagore.homework.submit', $homework->id), [
            'student_id' => $student->id,
            'submission_text' => 'The plant grew two centimetres and the sunlight supported photosynthesis.',
        ])->assertRedirect()->assertSessionHas('success');
        $resubmitted = DB::table('student_homework')->where('id', $submission->id)->firstOrFail();
        $this->assertSame(2, (int) $resubmitted->attempt_number);
        $this->assertCount(1, json_decode($resubmitted->grading_history, true));

        $this->actingAs($teacher)->patch(route('tagore.homework.grade', $submission->id), [
            'marks_obtained' => 92,
            'feedback' => 'Excellent revision.',
        ])->assertRedirect()->assertSessionHas('success');
        $finalSubmission = DB::table('student_homework')->where('id', $submission->id)->firstOrFail();
        $this->assertCount(2, json_decode($finalSubmission->grading_history, true));
        $this->assertEquals(92, (float) $finalSubmission->marks_obtained);
        $this->actingAs($parent)->get(route('tagore.homework.index'))->assertOk()->assertSee('Excellent revision.');
        $this->assertGreaterThanOrEqual(2, DB::table('notifications')->where('notifiable_id', $parent->id)->count());
    }

    public function test_homework_creator_cannot_approve_their_own_assignment(): void
    {
        [$owner, $institution, $teacher, $parent, $student, $academicYearId, $classId] = $this->fixture();
        $homeworkId = DB::table('homeworks')->insertGetId([
            'school_id' => $institution->school_id, 'academic_year_id' => $academicYearId,
            'standardLink_id' => $classId, 'teacher_id' => $teacher->id,
            'description' => 'Self approval guard test', 'date' => today(), 'submission_date' => today()->addDay(),
            'max_marks' => 100, 'created_by' => $owner->id, 'updated_by' => $owner->id,
            'status' => 'draft', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('homework_approvals')->insert([
            'homework_id' => $homeworkId, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($owner)->patch(route('tagore.homework.decide', $homeworkId), [
            'decision' => 'approved',
        ])->assertForbidden();
        $this->assertDatabaseHas('homeworks', ['id' => $homeworkId, 'status' => 'draft']);
    }
}
