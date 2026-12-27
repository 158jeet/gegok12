<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreExaminationTest extends TestCase
{
    public function test_native_examination_engine_contract_is_present(): void
    {
        foreach ([
            'app/Http/Controllers/Tagore/ExaminationController.php',
            'app/Console/Commands/Addon/InstallExamModule.php',
            'resources/views/tagore/examinations/index.blade.php',
            'resources/views/tagore/examinations/marks.blade.php',
            'resources/views/tagore/examinations/student-results.blade.php',
            'database/migrations/2026_10_30_090000_create_tagore_examination_engine.php',
        ] as $path) {
            $this->assertFileExists(base_path($path));
        }

        $migration = file_get_contents(base_path('database/migrations/2026_10_30_090000_create_tagore_examination_engine.php'));
        foreach (['tagore_exams', 'tagore_exam_subjects', 'tagore_exam_marks', 'tagore_exam_events', 'tagore_exam_mark_events', 'tagore_exam_grade_scales', 'standard_link_id', 'tagore_results', 'grade_remark', 'exam_id'] as $needle) {
            $this->assertStringContainsString($needle, $migration);
        }

        $installer = file_get_contents(base_path('app/Console/Commands/Addon/InstallExamModule.php'));
        $marksView = file_get_contents(base_path('resources/views/tagore/examinations/marks.blade.php'));
        $this->assertStringContainsString('data-absent-toggle', $marksView);
        $this->assertStringContainsString('data-marks-input', $marksView);

        $this->assertStringContainsString('2026_10_30_090000_create_tagore_examination_engine.php', $installer);
        $this->assertStringNotContainsString('gego-k12/exam', $installer);

        $controller = file_get_contents(base_path('app/Http/Controllers/Tagore/ExaminationController.php'));
        foreach (['MANAGERS', 'MARKS_ROLES', 'submitted', 'moderated', 'published', 'withdrawn', 'standard_link_id', 'tagore_results', 'class_teacher_links', 'student_academics', 'studentResults', 'saveGradeScale', 'tagore_exam_grade_scales', 'grade_remark'] as $needle) {
            $this->assertStringContainsString($needle, $controller);
        }
    }

    public function test_parent_cannot_open_staff_examination_workspace(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $this->actingAs($parent)->get(route('tagore.examinations.index'))->assertForbidden();
    }

    public function test_parent_can_only_view_a_linked_child_report_card(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $student = User::query()->where('email', 'student@tagore-demo.local')->firstOrFail();

        $this->actingAs($parent)
            ->get(route('tagore.results.student', $student->id))
            ->assertOk()
            ->assertSee('Published report card');

        $unlinkedStudent = User::query()->where('usergroup_id', 6)->where('id', '<>', $student->id)
            ->whereNotIn('id', DB::table('tagore_parent_students')->where('parent_user_id', $parent->id)->where('status', 'active')->select('student_id'))
            ->first();
        if ($unlinkedStudent) {
            $this->get(route('tagore.results.student', $unlinkedStudent->id))->assertForbidden();
        }
    }

    public function test_student_can_view_own_published_report_card(): void
    {
        $student = User::query()->where('email', 'student@tagore-demo.local')->firstOrFail();

        $this->actingAs($student)
            ->get(route('tagore.results.student', $student->id))
            ->assertOk()
            ->assertSee('Published report card')
            ->assertSee(route('tagore.dashboard'));
    }

    public function test_examination_routes_are_named_and_registered(): void
    {
        foreach ([
            'tagore.examinations.index',
            'tagore.examinations.store',
            'tagore.examinations.subjects.store',
            'tagore.examinations.marks',
            'tagore.examinations.marks.save',
            'tagore.examinations.submit',
            'tagore.examinations.grades.save',
            'tagore.examinations.moderate',
            'tagore.examinations.publish',
            'tagore.examinations.withdraw',
            'tagore.examinations.admit-cards',
            'tagore.examinations.admit-cards.available',
            'tagore.examinations.admit-card',
            'tagore.examinations.revaluation',
            'tagore.examinations.revaluation.store',
            'tagore.examinations.revaluation.decision',
            'tagore.results.student',
        ] as $name) {
            $this->assertNotNull(app('router')->getRoutes()->getByName($name), "Missing route: {$name}");
        }
    }


    public function test_parent_can_open_only_their_upcoming_admit_card_index(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $this->actingAs($parent)->get(route('tagore.examinations.admit-cards.available'))
            ->assertOk()->assertSee('Upcoming examination admit cards')->assertSee('Family workspace')->assertSee(route('tagore.parent.dashboard'));
    }

    public function test_student_can_open_admit_card_index_and_return_to_student_workspace(): void
    {
        $student = User::query()->where('email', 'student@tagore-demo.local')->firstOrFail();
        $this->actingAs($student)->get(route('tagore.examinations.admit-cards.available'))
            ->assertOk()->assertSee('Student workspace')->assertSee(route('tagore.dashboard'));
    }

    public function test_parent_revaluation_request_and_owner_decision_update_result_with_audit(): void
    {
        DB::beginTransaction();
        try {
            $parent = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
            $student = User::query()->where('email', 'student@tagore-demo.local')->firstOrFail();
            $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
            $this->assertDatabaseHas('tagore_parent_students', [
                'parent_user_id' => $parent->id, 'student_id' => $student->id, 'status' => 'active',
            ]);

            $academic = DB::table('student_academics')->where('user_id', $student->id)
                ->whereNull('deleted_at')->orderByDesc('academic_year_id')->first();
            $this->assertNotNull($academic);
            $institution = DB::table('tagore_institutions')->where('school_id', $student->school_id)
                ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
            $class = DB::table('standards_link')->where('id', $academic->standardLink_id)->firstOrFail();
            $subject = DB::table('subjects')->where('school_id', $student->school_id)
                ->where('academic_year_id', $academic->academic_year_id)
                ->where('standard_id', $class->standard_id)->where('section_id', $class->section_id)
                ->where('status', 1)->whereNull('deleted_at')->first();
            if (!$subject) {
                $subjectId = DB::table('subjects')->insertGetId([
                    'school_id' => $student->school_id, 'academic_year_id' => $academic->academic_year_id,
                    'standard_id' => $class->standard_id, 'section_id' => $class->section_id,
                    'name' => 'Revaluation Mathematics', 'type' => 'core', 'status' => 1,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $subject = DB::table('subjects')->where('id', $subjectId)->first();
            }

            $examId = DB::table('tagore_exams')->insertGetId([
                'institution_id' => $institution->id, 'academic_year_id' => $academic->academic_year_id,
                'standard_id' => $class->standard_id, 'standard_link_id' => $class->id,
                'name' => 'Revaluation acceptance exam', 'exam_type' => 'unit_test',
                'start_date' => today()->toDateString(), 'end_date' => today()->toDateString(),
                'status' => 'published', 'created_by' => $owner->id, 'published_by' => $owner->id,
                'published_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $examSubjectId = DB::table('tagore_exam_subjects')->insertGetId([
                'exam_id' => $examId, 'subject_id' => $subject->id, 'subject_name' => $subject->name,
                'max_marks' => 100, 'pass_marks' => 33, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $markId = DB::table('tagore_exam_marks')->insertGetId([
                'exam_subject_id' => $examSubjectId, 'student_id' => $student->id,
                'marks_obtained' => 70, 'is_absent' => false, 'entered_by' => $owner->id,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('tagore_exam_grade_scales')->insert([
                'exam_id' => $examId, 'grade' => 'A', 'min_percentage' => 80, 'max_percentage' => 100,
                'remark' => 'Excellent', 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('tagore_results')->insert([
                'exam_id' => $examId, 'student_id' => $student->id, 'institution_id' => $institution->id,
                'academic_year_id' => $academic->academic_year_id, 'exam_name' => 'Revaluation acceptance exam',
                'subject' => $subject->name, 'marks' => 70, 'max_marks' => 100, 'grade' => 'B',
                'grade_remark' => null, 'status' => 'published', 'published_at' => now(),
                'created_at' => now(), 'updated_at' => now(),
            ]);

            $this->actingAs($parent)->post(route('tagore.examinations.revaluation.store', $examId), [
                'student_id' => $student->id, 'exam_subject_id' => $examSubjectId,
                'request_reason' => 'Please recheck the long-answer marking in this subject.',
            ])->assertRedirect()->assertSessionHas('success');

            $requestId = (int) DB::table('tagore_exam_revaluation_requests')
                ->where('exam_id', $examId)->where('student_id', $student->id)->value('id');
            $this->assertGreaterThan(0, $requestId);

            $this->actingAs($owner)->patch(route('tagore.examinations.revaluation.decision', $requestId), [
                'decision' => 'approved', 'revised_marks' => 88, 'decision_note' => 'Second examiner verified the answer script.',
            ])->assertRedirect()->assertSessionHas('success');

            $this->assertDatabaseHas('tagore_exam_revaluation_requests', [
                'id' => $requestId, 'status' => 'approved', 'revised_marks' => 88,
            ]);
            $this->assertDatabaseHas('tagore_exam_marks', ['id' => $markId, 'marks_obtained' => 88]);
            $this->assertDatabaseHas('tagore_results', [
                'exam_id' => $examId, 'student_id' => $student->id, 'subject' => $subject->name,
                'marks' => 88, 'grade' => 'A', 'status' => 'published',
            ]);
            $this->assertDatabaseHas('tagore_exam_mark_events', [
                'exam_mark_id' => $markId, 'student_id' => $student->id, 'changed_by' => $owner->id,
            ]);
        } finally {
            DB::rollBack();
        }
    }

    public function test_parent_can_only_open_admit_card_for_a_linked_child_in_the_exam_class(): void
    {
        DB::beginTransaction();
        try {
            $parent = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
            $student = User::query()->where('email', 'student@tagore-demo.local')->firstOrFail();
            $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
            $academic = DB::table('student_academics')->where('user_id', $student->id)
                ->whereNull('deleted_at')->orderByDesc('academic_year_id')->firstOrFail();
            $institution = DB::table('tagore_institutions')->where('school_id', $student->school_id)
                ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
            $class = DB::table('standards_link')->where('id', $academic->standardLink_id)->firstOrFail();
            $examId = DB::table('tagore_exams')->insertGetId([
                'institution_id' => $institution->id, 'academic_year_id' => $academic->academic_year_id,
                'standard_id' => $class->standard_id, 'standard_link_id' => $class->id,
                'name' => 'Admit card acceptance exam', 'exam_type' => 'annual',
                'start_date' => today()->addDays(7)->toDateString(), 'end_date' => today()->addDays(9)->toDateString(),
                'status' => 'marks_entry', 'created_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $subject = DB::table('subjects')->where('school_id', $student->school_id)
                ->where('academic_year_id', $academic->academic_year_id)->where('standard_id', $class->standard_id)
                ->where('section_id', $class->section_id)->where('status', 1)->whereNull('deleted_at')->first();
            if (!$subject) {
                $subjectId = DB::table('subjects')->insertGetId([
                    'school_id' => $student->school_id, 'academic_year_id' => $academic->academic_year_id,
                    'standard_id' => $class->standard_id, 'section_id' => $class->section_id,
                    'name' => 'Admit Card Science', 'type' => 'core', 'status' => 1,
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $subject = DB::table('subjects')->where('id', $subjectId)->first();
            }
            DB::table('tagore_exam_subjects')->insert([
                'exam_id' => $examId, 'subject_id' => $subject->id, 'subject_name' => $subject->name,
                'max_marks' => 100, 'pass_marks' => 33, 'exam_date' => today()->addDays(7)->toDateString(),
                'start_time' => '09:00:00', 'duration_minutes' => 180, 'created_at' => now(), 'updated_at' => now(),
            ]);

            DB::table('tagore_exams')->where('id', $examId)->update(['status' => 'draft']);
            $this->actingAs($parent)->get(route('tagore.examinations.admit-card', [$examId, $student->id]))->assertNotFound();
            DB::table('tagore_exams')->where('id', $examId)->update(['status' => 'marks_entry']);
            $this->get(route('tagore.examinations.admit-card', [$examId, $student->id]))
                ->assertOk()->assertSee('Examination Admit Card')->assertSee($student->name)->assertSee($subject->name);

            $unlinked = User::query()->where('usergroup_id', 6)->where('id', '<>', $student->id)
                ->whereNotIn('id', DB::table('tagore_parent_students')->where('parent_user_id', $parent->id)
                    ->where('status', 'active')->select('student_id'))->first();
            if ($unlinked) {
                $this->get(route('tagore.examinations.admit-card', [$examId, $unlinked->id]))->assertForbidden();
            }
        } finally {
            DB::rollBack();
        }
    }

    public function test_owner_can_open_the_examination_workspace(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $this->actingAs($owner)->get(route('tagore.examinations.index'))->assertOk();
    }
}
