<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreSyllabusCoverageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function teachingFixture(): array
    {
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $class = DB::table('standards_link')->where('school_id', $teacher->school_id)
            ->where('class_teacher_id', $teacher->id)->where('status', 1)->whereNull('deleted_at')->first();
        $this->assertNotNull($class, 'The synthetic teacher must have an assigned class.');

        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $teacher->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->value('id');
        $this->assertGreaterThan(0, $institutionId);

        $subject = DB::table('subjects')->where('school_id', $teacher->school_id)
            ->where('academic_year_id', $class->academic_year_id)
            ->where('standard_id', $class->standard_id)
            ->where('section_id', $class->section_id)
            ->where('status', 1)->whereNull('deleted_at')->first();

        if (!$subject) {
            $subjectId = DB::table('subjects')->insertGetId([
                'school_id' => $teacher->school_id,
                'academic_year_id' => $class->academic_year_id,
                'standard_id' => $class->standard_id,
                'section_id' => $class->section_id,
                'name' => 'Syllabus Acceptance Mathematics',
                'code' => 'SYL-MATH',
                'type' => 'core',
                'status' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $subject = DB::table('subjects')->where('id', $subjectId)->first();
        }

        return [$teacher, $class, $institutionId, $subject];
    }

    public function test_teacher_can_submit_coverage_and_a_different_principal_must_approve_it(): void
    {
        [$teacher, $class, $institutionId, $subject] = $this->teachingFixture();

        $this->actingAs($teacher)->post(route('tagore.syllabus.units.store'), [
            'institution_id' => $institutionId,
            'standard_link_id' => $class->id,
            'subject_id' => $subject->id,
            'unit_code' => 'MATH-U1',
            'title' => 'Number systems',
            'sequence_no' => 1,
            'planned_sessions' => 5,
        ])->assertRedirect();

        $unitId = (int) DB::table('tagore_syllabus_units')->where('standard_link_id', $class->id)
            ->where('subject_id', $subject->id)->where('unit_code', 'MATH-U1')->value('id');
        $this->assertGreaterThan(0, $unitId);

        $this->actingAs($teacher)->patch(route('tagore.syllabus.units.coverage', $unitId), [
            'completed_sessions' => 5,
            'notes' => 'Completed all planned lessons and practice work.',
        ])->assertRedirect();

        $this->assertDatabaseHas('tagore_syllabus_coverage', [
            'unit_id' => $unitId,
            'completed_sessions' => 5,
            'status' => 'submitted',
            'updated_by' => $teacher->id,
        ]);

        $this->actingAs($teacher)->patch(route('tagore.syllabus.units.approve', $unitId))
            ->assertForbidden();

        $principal = User::query()->where('email', 'principal@tagore-demo.local')->firstOrFail();
        $this->actingAs($principal)->patch(route('tagore.syllabus.units.approve', $unitId))
            ->assertRedirect();

        $this->assertDatabaseHas('tagore_syllabus_coverage', [
            'unit_id' => $unitId,
            'status' => 'approved',
            'approved_by' => $principal->id,
        ]);
        $this->assertDatabaseHas('tagore_syllabus_coverage_events', [
            'unit_id' => $unitId,
            'event_type' => 'coverage_submitted',
            'actor_user_id' => $teacher->id,
        ]);
        $this->assertDatabaseHas('tagore_syllabus_coverage_events', [
            'unit_id' => $unitId,
            'event_type' => 'coverage_approved',
            'actor_user_id' => $principal->id,
        ]);
    }

    public function test_coverage_cannot_exceed_the_planned_sessions_or_duplicate_a_subject_sequence(): void
    {
        [$teacher, $class, $institutionId, $subject] = $this->teachingFixture();

        $this->actingAs($teacher)->post(route('tagore.syllabus.units.store'), [
            'institution_id' => $institutionId,
            'standard_link_id' => $class->id,
            'subject_id' => $subject->id,
            'unit_code' => 'MATH-U2',
            'title' => 'Algebra basics',
            'sequence_no' => 2,
            'planned_sessions' => 3,
        ])->assertRedirect();

        $unitId = (int) DB::table('tagore_syllabus_units')->where('unit_code', 'MATH-U2')->value('id');
        $this->actingAs($teacher)->patch(route('tagore.syllabus.units.coverage', $unitId), [
            'completed_sessions' => 4,
            'notes' => 'Invalid overrun',
        ])->assertStatus(422);

        $this->actingAs($teacher)->post(route('tagore.syllabus.units.store'), [
            'institution_id' => $institutionId,
            'standard_link_id' => $class->id,
            'subject_id' => $subject->id,
            'unit_code' => 'MATH-U2-DUP',
            'title' => 'Duplicate sequence',
            'sequence_no' => 2,
            'planned_sessions' => 2,
        ])->assertStatus(422);
    }
}
