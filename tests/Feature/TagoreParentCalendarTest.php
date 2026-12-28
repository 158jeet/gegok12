<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreParentCalendarTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_sees_only_published_school_and_linked_class_events_with_gallery_photos(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $studentId = (int) DB::table('tagore_parent_students')->where('parent_user_id', $parent->id)
            ->where('status', 'active')->value('student_id');
        $student = User::query()->whereKey($studentId)->where('usergroup_id', 6)->firstOrFail();
        $academic = DB::table('student_academics')->where('user_id', $studentId)
            ->where('school_id', $student->school_id)->whereNull('deleted_at')->orderByDesc('id')->firstOrFail();
        $schoolId = (int) $student->school_id;
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();

        $createEvent = function (string $title, string $type, string $status, ?int $standardId = null) use ($schoolId, $academic, $owner): int {
            return DB::table('events')->insertGetId([
                'school_id' => $schoolId,
                'academic_year_id' => $academic->academic_year_id,
                'standard_id' => $standardId,
                'batch' => 'Parent calendar QA',
                'select_type' => $type,
                'title' => $title,
                'description' => 'Calendar acceptance fixture',
                'category' => 'education',
                'location' => 'School auditorium',
                'color' => '#315b8a',
                'start_date' => now()->addDays(5),
                'end_date' => now()->addDays(5)->addHour(),
                'allDay' => 0,
                'status' => $status,
                'created_by' => $owner->id,
                'updated_by' => $owner->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        };

        $schoolEventId = $createEvent('Parent QA School Assembly', 'school', 'active');
        $classEventId = $createEvent('Parent QA Class Exhibition', 'class', 'active', (int) $academic->standardLink_id);
        $inactiveEventId = $createEvent('Parent QA Draft Event', 'school', 'inactive');

        DB::table('event_galleries')->insert([
            'school_id' => $schoolId,
            'event_id' => $schoolEventId,
            'path' => 'qa/parent-calendar-school-event.jpg',
            'created_by' => $owner->id,
            'updated_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $eventDate = now()->addDays(5)->toDateString();
        $month = now()->addDays(5)->format('Y-m');
        $this->actingAs($parent)->get(route('tagore.parent.calendar', ['month' => $month, 'date' => $eventDate]))
            ->assertOk()
            ->assertSee('Month')
            ->assertSee('List')
            ->assertSee('Events for '.\Carbon\Carbon::parse($eventDate)->format('d M Y'))
            ->assertSee('Parent QA School Assembly')
            ->assertSee('Parent QA Class Exhibition')
            ->assertSee('qa/parent-calendar-school-event.jpg')
            ->assertDontSee('Parent QA Draft Event');

        $this->assertDatabaseHas('events', ['id' => $schoolEventId]);
        $this->assertDatabaseHas('events', ['id' => $classEventId]);
        $this->assertDatabaseHas('events', ['id' => $inactiveEventId]);

        $this->actingAs($parent)->get(route('tagore.parent.dashboard'))
            ->assertOk()->assertSee('Live feed')->assertSee('Parent QA School Assembly');
    }

    public function test_non_parent_cannot_open_parent_calendar(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->get(route('tagore.parent.calendar'))->assertForbidden();
    }
}
