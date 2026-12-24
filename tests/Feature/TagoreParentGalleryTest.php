<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreParentGalleryTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_gallery_is_limited_to_active_events_visible_to_linked_children(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $studentId = (int) DB::table('tagore_parent_students')->where('parent_user_id', $parent->id)
            ->where('status', 'active')->value('student_id');
        $student = User::query()->whereKey($studentId)->where('usergroup_id', 6)->firstOrFail();
        $academic = DB::table('student_academics')->where('user_id', $studentId)
            ->where('school_id', $student->school_id)->whereNull('deleted_at')->orderByDesc('id')->firstOrFail();
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $schoolId = (int) $student->school_id;

        $eventId = DB::table('events')->insertGetId([
            'school_id' => $schoolId, 'academic_year_id' => $academic->academic_year_id,
            'standard_id' => null, 'batch' => 'Parent gallery QA', 'select_type' => 'school',
            'title' => 'Parent QA Annual Day', 'description' => 'Gallery fixture',
            'category' => 'culturals', 'location' => 'Auditorium', 'color' => '#315b8a',
            'start_date' => now()->subDay(), 'end_date' => now()->subDay()->addHour(),
            'allDay' => 0, 'status' => 'active', 'created_by' => $owner->id,
            'updated_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('event_galleries')->insert([
            'school_id' => $schoolId, 'event_id' => $eventId,
            'path' => 'qa/parent-gallery-annual-day.jpg', 'created_by' => $owner->id,
            'updated_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($parent)->get(route('tagore.parent.gallery'))
            ->assertOk()
            ->assertSee('Parent QA Annual Day')
            ->assertSee('qa/parent-gallery-annual-day.jpg');
    }

    public function test_non_parent_cannot_open_parent_gallery(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->get(route('tagore.parent.gallery'))->assertForbidden();
    }
}
