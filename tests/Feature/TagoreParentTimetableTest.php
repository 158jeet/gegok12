<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreParentTimetableTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_sees_linked_child_weekly_timetable_and_approved_substitution(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $studentId = (int) DB::table('tagore_parent_students')->where('parent_user_id', $parent->id)
            ->where('status', 'active')->value('student_id');
        $student = User::query()->whereKey($studentId)->where('usergroup_id', 6)->firstOrFail();
        $academic = DB::table('student_academics')->where('user_id', $studentId)
            ->where('school_id', $student->school_id)->whereNull('deleted_at')->orderByDesc('id')->firstOrFail();
        $link = DB::table('standards_link')->where('id', $academic->standardLink_id)->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $student->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $subjectId = DB::table('subjects')->insertGetId([
            'school_id' => $student->school_id, 'academic_year_id' => $academic->academic_year_id,
            'standard_id' => $link->standard_id, 'section_id' => $link->section_id,
            'name' => 'Parent QA Mathematics', 'code' => 'PQA-MATH', 'type' => 'core',
            'status' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $slotId = DB::table('tagore_timetable_slots')->insertGetId([
            'institution_id' => $institution->id, 'academic_year_id' => $academic->academic_year_id,
            'standard_link_id' => $academic->standardLink_id, 'teacher_id' => $teacher->id,
            'subject_id' => $subjectId, 'room' => 'Room QA 101', 'day_of_week' => today()->dayOfWeekIso,
            'period_no' => 15, 'starts_at' => '15:00:00', 'ends_at' => '15:45:00',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $substitute = User::factory()->create([
            'name' => 'Parent QA Substitute Teacher', 'email' => 'parent-qa-substitute-' . Str::lower(Str::random(6)) . '@example.invalid',
            'school_id' => $student->school_id, 'usergroup_id' => 5,
        ]);
        DB::table('tagore_timetable_substitutions')->insert([
            'institution_id' => $institution->id, 'slot_id' => $slotId,
            'original_teacher_id' => $teacher->id, 'substitute_teacher_id' => $substitute->id,
            'substitution_date' => today()->toDateString(), 'reason' => 'QA approved substitution',
            'status' => 'approved', 'requested_by' => $owner->id, 'decided_by' => $owner->id,
            'decided_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($parent)->get(route('tagore.parent.timetable'))
            ->assertOk()->assertSee($student->name)->assertSee('Parent QA Mathematics')
            ->assertSee('Parent QA Substitute Teacher')->assertSee('Substitute today')
            ->assertSee('Room QA 101');
    }

    public function test_non_parent_cannot_open_parent_timetable(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->get(route('tagore.parent.timetable'))->assertForbidden();
    }
}
