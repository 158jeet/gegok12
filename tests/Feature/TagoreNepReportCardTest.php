<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreNepReportCardTest extends TestCase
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

    public function test_nep_hpc_template_teacher_assessment_and_parent_publication_are_audited(): void
    {
        foreach (['tagore.report-cards.index', 'tagore.report-cards.templates.store', 'tagore.report-cards.competencies.store', 'tagore.report-cards.competencies.approve', 'tagore.results.holistic'] as $routeName) {
            $this->assertNotNull(app('router')->getRoutes()->getByName($routeName));
        }
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $student = User::query()->where('email', 'student@tagore-demo.local')->firstOrFail();
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $student->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $academic = DB::table('student_academics')->where('user_id', $student->id)
            ->whereNull('deleted_at')->orderByDesc('academic_year_id')->firstOrFail();
        $class = DB::table('standards_link')->where('id', $academic->standardLink_id)->firstOrFail();
        $subject = DB::table('subjects')->where('school_id', $student->school_id)
            ->where('academic_year_id', $academic->academic_year_id)->where('standard_id', $class->standard_id)
            ->where('section_id', $class->section_id)->where('status', 1)->whereNull('deleted_at')->first();
        if (!$subject) {
            $subjectId = DB::table('subjects')->insertGetId([
                'school_id' => $student->school_id, 'academic_year_id' => $academic->academic_year_id,
                'standard_id' => $class->standard_id, 'section_id' => $class->section_id,
                'name' => 'NEP-HPC Subject', 'type' => 'core', 'status' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $subject = DB::table('subjects')->where('id', $subjectId)->first();
        }

        $teacherRoleId = (int) DB::table('tagore_roles')->where('code', 'TEACHER')->value('id');
        DB::table('tagore_user_roles')->insertOrIgnore([
            'user_id' => $teacher->id, 'role_id' => $teacherRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('class_teacher_links')->insertOrIgnore([
            'school_id' => $student->school_id, 'academic_year_id' => $academic->academic_year_id,
            'standardLink_id' => $class->id, 'subject_id' => $subject->id, 'teacher_id' => $teacher->id,
            'no_of_periods' => 5, 'remaining_periods' => 5, 'subject_type' => 'core',
            'status' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('tagore.report-cards.templates.store'), [
            'institution_id' => $institution->id, 'academic_year_id' => $academic->academic_year_id,
            'name' => 'NEP-HPC Acceptance Template',
            'domains_text' => "Communication\nCritical thinking\nCollaboration",
            'show_subject_marks' => 1, 'show_teacher_comments' => 1,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_report_card_templates', [
            'institution_id' => $institution->id, 'academic_year_id' => $academic->academic_year_id,
            'approved_by' => $owner->id, 'status' => 'active',
        ]);

        $this->actingAs($teacher)->post(route('tagore.report-cards.competencies.store'), [
            'institution_id' => $institution->id, 'academic_year_id' => $academic->academic_year_id,
            'standard_link_id' => $class->id, 'student_id' => $student->id,
            'domain' => 'Communication', 'competency' => 'Explains ideas clearly',
            'rating' => 4, 'teacher_comment' => 'Communicates reasoning with relevant evidence.',
        ])->assertRedirect()->assertSessionHas('success');

        $assessment = DB::table('tagore_student_competency_assessments')->where('student_id', $student->id)
            ->where('academic_year_id', $academic->academic_year_id)->where('domain', 'Communication')->firstOrFail();
        $this->assertSame('submitted', $assessment->status);

        $this->actingAs($parent)->get(route('tagore.results.holistic', [$student->id, $academic->academic_year_id]))
            ->assertOk()->assertDontSee('Explains ideas clearly');

        $this->actingAs($owner)->patch(route('tagore.report-cards.competencies.approve', $assessment->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_student_competency_assessments', [
            'id' => $assessment->id, 'status' => 'approved', 'approved_by' => $owner->id,
        ]);
        $this->assertDatabaseHas('tagore_student_competency_events', [
            'assessment_id' => $assessment->id, 'event_type' => 'approved',
            'from_status' => 'submitted', 'to_status' => 'approved',
        ]);

        $this->actingAs($parent)->get(route('tagore.results.holistic', [$student->id, $academic->academic_year_id]))
            ->assertOk()->assertSee('Explains ideas clearly')->assertSee('Communicates reasoning with relevant evidence.');
    }

    public function test_teacher_cannot_submit_competency_for_unassigned_class(): void
    {
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $student = User::query()->where('email', 'student@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $student->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $academic = DB::table('student_academics')->where('user_id', $student->id)->whereNull('deleted_at')->firstOrFail();
        $templateId = DB::table('tagore_report_card_templates')->insertGetId([
            'institution_id' => $institution->id, 'academic_year_id' => $academic->academic_year_id,
            'name' => 'Scope Template', 'domains_json' => json_encode(['Communication']),
            'show_subject_marks' => true, 'show_teacher_comments' => true,
            'status' => 'active', 'created_by' => $teacher->id, 'approved_by' => $teacher->id,
            'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $class = DB::table('standards_link')->where('id', $academic->standardLink_id)->firstOrFail();
        $teacherRoleId = (int) DB::table('tagore_roles')->where('code', 'TEACHER')->value('id');
        DB::table('tagore_user_roles')->insertOrIgnore([
            'user_id' => $teacher->id, 'role_id' => $teacherRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('class_teacher_links')->where('teacher_id', $teacher->id)->where('standardLink_id', $class->id)->delete();
        $this->actingAs($teacher)->post(route('tagore.report-cards.competencies.store'), [
            'institution_id' => $institution->id, 'academic_year_id' => $academic->academic_year_id,
            'standard_link_id' => $class->id, 'student_id' => $student->id,
            'domain' => 'Communication', 'competency' => 'Out-of-scope competency',
            'rating' => 3,
        ])->assertForbidden();
    }
}
