<?php

namespace Tests\Feature;

use App\Models\School;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreStudentLifecycleActionsTest extends TestCase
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
        $sourceInstitution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $targetSchool = School::factory()->create(['name' => 'Lifecycle Target ' . Str::uuid()]);
        $targetInstitutionId = DB::table('tagore_institutions')->insertGetId([
            'tagore_group_id' => $sourceInstitution->tagore_group_id,
            'school_id' => $targetSchool->id,
            'code' => 'LIFE-' . strtoupper(bin2hex(random_bytes(4))),
            'display_name' => 'Lifecycle Transfer QA',
            'type' => 'school',
            'status' => 'active',
            'settings_json' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $sourceYearId = DB::table('academic_years')->insertGetId([
            'school_id' => $sourceInstitution->school_id,
            'name' => 'Lifecycle Source ' . Str::uuid(),
            'description' => 'Student lifecycle transfer acceptance',
            'start_date' => now()->subYear()->startOfYear(),
            'end_date' => now()->subYear()->endOfYear(),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $targetYearId = DB::table('academic_years')->insertGetId([
            'school_id' => $targetSchool->id,
            'name' => 'Lifecycle Target ' . Str::uuid(),
            'description' => 'Student lifecycle transfer acceptance',
            'start_date' => now()->startOfYear(),
            'end_date' => now()->endOfYear(),
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $standardId = (int) DB::table('standards')->where('school_id', $sourceInstitution->school_id)->value('id');
        $sectionId = (int) DB::table('sections')->where('school_id', $sourceInstitution->school_id)->value('id');
        $teacherId = (int) User::query()->where('email', 'teacher@tagore-demo.local')->value('id');
        $this->assertGreaterThan(0, $standardId);
        $this->assertGreaterThan(0, $sectionId);
        $this->assertGreaterThan(0, $teacherId);
        $targetLinkId = DB::table('standards_link')->insertGetId([
            'school_id' => $targetSchool->id,
            'academic_year_id' => $targetYearId,
            'class_teacher_id' => $teacherId,
            'standard_id' => $standardId,
            'section_id' => $sectionId,
            'status' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $student = User::factory()->create([
            'school_id' => $sourceInstitution->school_id,
            'usergroup_id' => 6,
            'name' => 'Lifecycle Transfer Student ' . Str::uuid(),
        ]);
        $sourceAcademicId = DB::table('student_academics')->insertGetId([
            'school_id' => $sourceInstitution->school_id,
            'academic_year_id' => $sourceYearId,
            'user_id' => $student->id,
            'standardLink_id' => null,
            'roll_number' => 'LIFE-' . $student->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, $sourceInstitution, $targetInstitutionId, $student, $sourceYearId, $targetYearId, $targetLinkId, $sourceAcademicId, $targetSchool->id];
    }

    public function test_transfer_is_audited_and_can_be_reversed_without_erasing_history(): void
    {
        [$owner, $sourceInstitution, $targetInstitutionId, $student, $sourceYearId, $targetYearId, $targetLinkId, $sourceAcademicId, $targetSchoolId] = $this->fixture();

        $this->actingAs($owner)->post(route('tagore.students.lifecycle.store'), [
            'action_type' => 'transfer',
            'institution_id' => $sourceInstitution->id,
            'student_id' => $student->id,
            'source_academic_year_id' => $sourceYearId,
            'target_institution_id' => $targetInstitutionId,
            'target_academic_year_id' => $targetYearId,
            'target_standard_link_id' => $targetLinkId,
            'roll_number' => 'NEW-' . $student->id,
            'effective_on' => today()->toDateString(),
            'reason' => 'Approved inter-institution transfer',
        ])->assertRedirect()->assertSessionHas('success');

        $action = DB::table('tagore_student_lifecycle_actions')->where('student_id', $student->id)
            ->where('action_type', 'transfer')->firstOrFail();
        $targetAcademic = DB::table('student_academics')->where('school_id', $targetSchoolId)
            ->where('academic_year_id', $targetYearId)->where('user_id', $student->id)
            ->whereNull('deleted_at')->firstOrFail();

        $this->assertSame($targetSchoolId, (int) DB::table('users')->where('id', $student->id)->value('school_id'));
        $this->assertDatabaseHas('student_academics', ['id' => $sourceAcademicId]);
        $this->assertNotNull(DB::table('student_academics')->where('id', $sourceAcademicId)->value('deleted_at'));
        $this->assertSame('NEW-' . $student->id, $targetAcademic->roll_number);

        $this->actingAs($owner)->post(route('tagore.students.lifecycle.undo', $action->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame((int) $sourceInstitution->school_id, (int) DB::table('users')->where('id', $student->id)->value('school_id'));
        $this->assertNull(DB::table('student_academics')->where('id', $sourceAcademicId)->value('deleted_at'));
        $this->assertNotNull(DB::table('student_academics')->where('id', $targetAcademic->id)->value('deleted_at'));
        $this->assertDatabaseHas('tagore_student_lifecycle_actions', [
            'student_id' => $student->id,
            'action_type' => 'reversal',
            'reverses_action_id' => $action->id,
        ]);
        $this->actingAs($owner)->post(route('tagore.students.lifecycle.undo', $action->id))->assertStatus(409);
    }

    public function test_readmission_restores_an_archived_student_and_can_be_reversed(): void
    {
        [$owner, $sourceInstitution, $targetInstitutionId, $student, $sourceYearId, $targetYearId, $targetLinkId, $sourceAcademicId, $targetSchoolId] = $this->fixture();
        $archivedAcademicId = DB::table('student_academics')->insertGetId([
            'school_id' => $targetSchoolId,
            'academic_year_id' => $targetYearId,
            'user_id' => $student->id,
            'standardLink_id' => $targetLinkId,
            'roll_number' => 'ARCH-' . $student->id,
            'created_at' => now()->subYear(),
            'updated_at' => now()->subYear(),
            'deleted_at' => now()->subMonth(),
        ]);

        $this->actingAs($owner)->post(route('tagore.students.lifecycle.store'), [
            'action_type' => 'readmission',
            'institution_id' => $targetInstitutionId,
            'student_id' => $student->id,
            'target_academic_year_id' => $targetYearId,
            'target_standard_link_id' => $targetLinkId,
            'roll_number' => 'READMIT-' . $student->id,
            'effective_on' => today()->toDateString(),
            'reason' => 'Approved re-admission',
        ])->assertRedirect()->assertSessionHas('success');

        $action = DB::table('tagore_student_lifecycle_actions')->where('student_id', $student->id)
            ->where('action_type', 'readmission')->firstOrFail();
        $newAcademic = DB::table('student_academics')->where('school_id', $targetSchoolId)
            ->where('academic_year_id', $targetYearId)->where('user_id', $student->id)
            ->whereNull('deleted_at')->firstOrFail();
        $this->assertSame($targetSchoolId, (int) DB::table('users')->where('id', $student->id)->value('school_id'));
        $this->assertSame('READMIT-' . $student->id, $newAcademic->roll_number);

        $this->actingAs($owner)->post(route('tagore.students.lifecycle.undo', $action->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame((int) $sourceInstitution->school_id, (int) DB::table('users')->where('id', $student->id)->value('school_id'));
        $this->assertNotNull(DB::table('student_academics')->where('id', $archivedAcademicId)->value('deleted_at'));
        $this->assertNotNull(DB::table('student_academics')->where('id', $newAcademic->id)->value('deleted_at'));
        $this->assertDatabaseHas('tagore_student_lifecycle_actions', [
            'student_id' => $student->id,
            'action_type' => 'reversal',
            'reverses_action_id' => $action->id,
        ]);
    }
}
