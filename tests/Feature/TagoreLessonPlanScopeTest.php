<?php

namespace Tests\Feature;

use App\Http\Controllers\Teacher\LessonPlanController;
use App\Models\LessonPlan;
use App\Models\Teacherlink;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreLessonPlanScopeTest extends TestCase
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

    public function test_teacher_search_and_list_are_limited_to_own_current_school_assignment(): void
    {
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $principal = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->assertSame((int) $teacher->school_id, (int) $principal->school_id);

        $student = User::query()->where('email', 'student@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacherLink = $this->teacherLinkForStudent($teacher, $student);
        $otherTeacherLink = Teacherlink::query()->where('school_id', $teacher->school_id)
            ->where('academic_year_id', $teacherLink->academic_year_id)
            ->where('teacher_id', '!=', $teacher->id)->first();
        if (!$otherTeacherLink) {
            $secondTeacher = User::factory()->create([
                'school_id' => $teacher->school_id, 'usergroup_id' => 5, 'status' => 'active',
                'name' => 'QA Second Lesson Teacher', 'email' => 'lesson-teacher-'.bin2hex(random_bytes(4)).'@tagore-demo.local',
            ]);
            $secondSubjectId = DB::table('subjects')->where('school_id', $teacher->school_id)
                ->where('id', '!=', $teacherLink->subject_id)->orderBy('id')->value('id');
            $secondStandardLinkId = null;
            if (!$secondSubjectId) {
                $secondStandardLinkId = DB::table('standards_link')->where('school_id', $teacher->school_id)
                    ->where('academic_year_id', $teacherLink->academic_year_id)
                    ->where('id', '!=', $teacherLink->standardLink_id)->orderBy('id')->value('id');
            }
            if (!$secondSubjectId && !$secondStandardLinkId) {
                $this->markTestSkipped('A second active teacher/class assignment is required for lesson-plan scope acceptance.');
            }
            $otherTeacherLink = Teacherlink::create([
                'school_id' => $teacherLink->school_id,
                'academic_year_id' => $teacherLink->academic_year_id,
                'standardLink_id' => $secondStandardLinkId ?: $teacherLink->standardLink_id,
                'subject_id' => $secondSubjectId ?: $teacherLink->subject_id,
                'teacher_id' => $secondTeacher->id,
            ]);
        }

        $ownPlan = $this->createLessonPlan($teacherLink->id, 'Own teacher lesson plan');
        $otherPlan = $this->createLessonPlan($otherTeacherLink->id, 'Foreign teacher lesson plan');
        $controller = app(LessonPlanController::class);

        $this->actingAs($teacher);
        $teacherList = $controller->list(new Request(['searches' => 'Own teacher lesson plan']), 'approved');
        $this->assertSame([$ownPlan->id], collect($teacherList->resolve())->pluck('id')->map(fn ($id) => (int) $id)->all());

        $search = new Request(['searches' => 'Foreign teacher lesson plan']);
        $this->assertCount(0, $controller->list($search, 'approved')->resolve());

        $this->actingAs($principal);
        $principalList = $controller->list(new Request(['searches' => 'teacher lesson plan']), 'approved');
        $this->assertEqualsCanonicalizing(
            [$ownPlan->id, $otherPlan->id],
            collect($principalList->resolve())->pluck('id')->map(fn ($id) => (int) $id)->all()
        );

        $this->actingAs($owner);
        $ownerList = $controller->list(new Request(['searches' => 'teacher lesson plan']), 'approved');
        $this->assertEqualsCanonicalizing(
            [$ownPlan->id, $otherPlan->id],
            collect($ownerList->resolve())->pluck('id')->map(fn ($id) => (int) $id)->all()
        );
    }

    public function test_expired_principal_assignment_cannot_review_lesson_plans(): void
    {
        $principal = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        DB::table('tagore_user_roles')->where('user_id', $principal->id)->where('status', 'active')
            ->update(['end_date' => today()->subDay()->toDateString()]);

        $this->actingAs($principal);
        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        app(LessonPlanController::class)->list(new Request(), 'pending');
    }

    public function test_student_and_parent_api_only_returns_published_plans_for_their_authorized_class(): void
    {
        $student = User::query()->where('email', 'student@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacherLink = $this->teacherLinkForStudent($teacher, $student);

        $publishedPlan = $this->createLessonPlan($teacherLink->id, 'Published student lesson');
        $draftPlan = $this->createLessonPlan($teacherLink->id, 'Unpublished student lesson', 'draft', 0);
        $api = app(\App\Http\Controllers\Api\LessonPlanController::class);

        $this->actingAs($student);
        $studentResponse = $api->index((int) $student->id)->getData(true);
        $studentPlanIds = collect($studentResponse['data'])->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertContains((int) $publishedPlan->id, $studentPlanIds);
        $this->assertNotContains((int) $draftPlan->id, $studentPlanIds);

        $this->actingAs($parent);
        $parentResponse = $api->index((int) $student->id)->getData(true);
        $parentPlanIds = collect($parentResponse['data'])->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->assertContains((int) $publishedPlan->id, $parentPlanIds);
        $this->assertNotContains((int) $draftPlan->id, $parentPlanIds);
    }

    private function teacherLinkForStudent(User $teacher, User $student): Teacherlink
    {
        $academicYear = \App\Helpers\SiteHelper::getAcademicYear((int) $student->school_id);
        $standardLinkId = $student->studentAcademicLatest?->standardLink_id;
        $subjectId = DB::table('subjects')->where('school_id', $student->school_id)->orderBy('id')->value('id');
        if (!$academicYear || !$standardLinkId || !$subjectId) {
            $this->markTestSkipped('A current student class, academic year and subject are required for lesson-plan acceptance.');
        }

        return Teacherlink::firstOrCreate([
            'school_id' => $student->school_id,
            'academic_year_id' => $academicYear->id,
            'standardLink_id' => $standardLinkId,
            'subject_id' => $subjectId,
            'teacher_id' => $teacher->id,
        ]);
    }

    private function createLessonPlan(int $teacherLinkId, string $title, string $status = 'approved', int $published = 1): LessonPlan
    {
        return LessonPlan::create([
            'teacher_link_id' => $teacherLinkId,
            'unit_no' => 1,
            'unit_name' => 'QA Unit',
            'description' => 'QA lesson plan description',
            'title' => $title,
            'duration' => '00:45:00',
            'objective' => 'QA learning objective',
            'materials_required' => 'Notebook',
            'introduction' => 'Introduction',
            'procedure' => 'Procedure',
            'conclusion' => 'Conclusion',
            'notes' => 'Notes',
            'assessment' => 'Assessment',
            'modification' => 'Modification',
            'status' => $status,
            'is_published' => $published,
            'published_at' => $published ? now() : null,
            'start_date' => today()->toDateString(),
            'end_date' => today()->addDays(7)->toDateString(),
        ]);
    }
}
