<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreRecruitmentTest extends TestCase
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

    public function test_recruitment_routes_are_registered_and_parent_is_denied(): void
    {
        foreach (['tagore.recruitment.index', 'tagore.recruitment.store', 'tagore.recruitment.stage'] as $route) {
            $this->assertNotNull(app('router')->getRoutes()->getByName($route));
        }

        $parent = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $this->actingAs($parent)->get(route('tagore.recruitment.index'))->assertForbidden();
    }

    public function test_hr_recruitment_access_is_limited_to_assigned_institutions(): void
    {
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $institutions = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->orderBy('id')->get();
        $this->assertGreaterThanOrEqual(2, $institutions->count());
        $assigned = $institutions->first();
        $other = $institutions->firstWhere('id', '<>', $assigned->id);
        $hrRoleId = (int) DB::table('tagore_roles')->where('code', 'HR')->value('id');
        DB::table('tagore_user_roles')->insertOrIgnore([
            'user_id' => $teacher->id, 'role_id' => $hrRoleId, 'institution_id' => $assigned->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($teacher)->get(route('tagore.recruitment.index'))->assertOk();
        $this->post(route('tagore.recruitment.store'), [
            'institution_id' => $other->id, 'full_name' => 'Out of scope applicant',
            'position' => 'Teacher', 'employment_type' => 'full_time', 'experience_years' => 1,
        ])->assertForbidden();
    }

    public function test_owner_can_move_candidate_through_interview_offer_and_hire_with_employee_link_and_audit(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $teacherRoleId = (int) DB::table('tagore_roles')->where('code', 'TEACHER')->value('id');
        DB::table('tagore_user_roles')->insertOrIgnore([
            'user_id' => $teacher->id, 'role_id' => $teacherRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $email = 'candidate+'.Str::uuid().'@example.test';
        $this->actingAs($owner)->post(route('tagore.recruitment.store'), [
            'institution_id' => $institution->id, 'full_name' => 'Recruitment Test Candidate',
            'email' => $email, 'phone' => '9000000001', 'position' => 'Mathematics Teacher',
            'employment_type' => 'full_time', 'experience_years' => 4.5,
            'expected_salary' => 48000, 'notice_period_days' => 30, 'source' => 'Referral',
        ])->assertRedirect()->assertSessionHas('success');

        $candidate = DB::table('tagore_recruitment_candidates')->where('institution_id', $institution->id)
            ->where('email', $email)->firstOrFail();
        $this->assertSame('applied', $candidate->status);

        $this->patch(route('tagore.recruitment.stage', $candidate->id), ['status' => 'screening'])
            ->assertRedirect()->assertSessionHas('success');
        $this->patch(route('tagore.recruitment.stage', $candidate->id), [
            'status' => 'interview', 'interview_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'interview_feedback' => 'Panel interview scheduled.',
        ])->assertRedirect();
        $this->patch(route('tagore.recruitment.stage', $candidate->id), [
            'status' => 'offered', 'interview_feedback' => 'Selected after panel review.',
        ])->assertRedirect();
        $this->patch(route('tagore.recruitment.stage', $candidate->id), [
            'status' => 'hired', 'employee_user_id' => $teacher->id,
            'notes' => 'Linked to the existing staff identity.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('tagore_recruitment_candidates', [
            'id' => $candidate->id, 'status' => 'hired', 'employee_user_id' => $teacher->id,
        ]);
        $this->assertSame(5, DB::table('tagore_recruitment_events')->where('candidate_id', $candidate->id)->count());
        $this->assertDatabaseHas('tagore_recruitment_events', [
            'candidate_id' => $candidate->id, 'event_type' => 'stage_changed',
            'from_status' => 'offered', 'to_status' => 'hired',
        ]);

        $this->patch(route('tagore.recruitment.stage', $candidate->id), ['status' => 'screening'])
            ->assertStatus(409);
    }

    public function test_candidate_cannot_be_hired_without_linking_an_active_staff_account(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $candidateId = DB::table('tagore_recruitment_candidates')->insertGetId([
            'institution_id' => $institution->id, 'full_name' => 'Offer Candidate',
            'position' => 'Science Teacher', 'employment_type' => 'full_time',
            'experience_years' => 2, 'status' => 'offered', 'created_by' => $owner->id,
            'updated_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($owner)->patch(route('tagore.recruitment.stage', $candidateId), [
            'status' => 'hired', 'decision_note' => 'No linked account.',
        ])->assertStatus(422);
        $this->assertDatabaseHas('tagore_recruitment_candidates', ['id' => $candidateId, 'status' => 'offered']);
    }
}
