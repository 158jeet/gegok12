<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreParentStudyCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_sees_courses_and_published_resources_for_linked_child_school(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $studentId = (int) DB::table('tagore_parent_students')->where('parent_user_id', $parent->id)
            ->where('status', 'active')->value('student_id');
        $student = User::query()->whereKey($studentId)->where('usergroup_id', 6)->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $student->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->value('id');
        $this->assertGreaterThan(0, $institutionId);

        $courseId = DB::table('tagore_course_records')->insertGetId([
            'institution_id' => $institutionId, 'title' => 'Parent Study Center QA Course',
            'code' => 'PSC-QA', 'description' => 'Linked-school course', 'grade_range' => '6-8',
            'capacity' => 30, 'fee' => 0, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_course_enrollments')->insert([
            'course_id' => $courseId, 'student_id' => $studentId, 'enrolled_at' => now(),
            'progress' => 42.5, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_content_records')->insert([
            'institution_id' => $institutionId, 'title' => 'Parent Study Center QA Worksheet',
            'content_type' => 'worksheet', 'path' => 'qa/parent-study-center-worksheet.pdf',
            'grade_range' => '6-8', 'subject' => 'Mathematics', 'access_json' => null,
            'status' => 'published', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_content_records')->insert([
            'institution_id' => $institutionId, 'title' => 'Parent Study Center QA Draft',
            'content_type' => 'worksheet', 'path' => null, 'grade_range' => '6-8',
            'subject' => 'Mathematics', 'access_json' => null, 'status' => 'draft',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($parent)->get(route('tagore.parent.study-center'))
            ->assertOk()
            ->assertSee('Parent Study Center QA Course')
            ->assertSee('42.5% progress')
            ->assertSee('Parent Study Center QA Worksheet')
            ->assertDontSee('Parent Study Center QA Draft');
    }

    public function test_non_parent_cannot_open_parent_study_center(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->get(route('tagore.parent.study-center'))->assertForbidden();
    }
}
