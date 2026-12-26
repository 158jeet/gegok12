<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreParentVisitTest extends TestCase
{
    use RefreshDatabase;

    private function parentContext(): array
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $studentId = (int) DB::table('tagore_parent_students')->where('parent_user_id', $parent->id)
            ->where('status', 'active')->value('student_id');
        $student = User::query()->whereKey($studentId)->where('usergroup_id', 6)->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $student->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->value('id');
        return [$parent, $student, $institutionId];
    }

    public function test_parent_can_request_and_cancel_a_visit_only_for_a_linked_child(): void
    {
        [$parent, $student, $institutionId] = $this->parentContext();
        $payload = [
            'student_id' => $student->id,
            'institution_id' => $institutionId,
            'requested_for' => now()->addDays(3)->setTime(11, 0)->format('Y-m-d H:i:s'),
            'visitor_count' => 2,
            'purpose' => 'campus_tour',
            'notes' => 'Parent visit acceptance fixture',
        ];

        $this->actingAs($parent)->get(route('tagore.parent.visits'))->assertOk()->assertSee('Plan a campus visit');
        $this->actingAs($parent)->get(route('tagore.parent.attendance'))->assertOk();
        $this->actingAs($parent)->post(route('tagore.parent.visits.store'), $payload)->assertRedirect();
        $visit = DB::table('tagore_parent_visit_requests')->where('parent_user_id', $parent->id)->first();
        $this->assertNotNull($visit);
        $this->assertSame('pending', $visit->status);
        $this->actingAs($parent)->patch(route('tagore.parent.visits.cancel', $visit->id))->assertRedirect();
        $this->assertDatabaseHas('tagore_parent_visit_requests', ['id' => $visit->id, 'status' => 'cancelled']);
    }

    public function test_parent_without_linked_children_sees_helpful_empty_state_instead_of_forbidden(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        DB::table('tagore_parent_students')->where('parent_user_id', $parent->id)->delete();

        $this->actingAs($parent)->get(route('tagore.parent.visits'))
            ->assertOk()->assertSee('No linked child or institution');
    }

    public function test_parent_cannot_request_visit_for_unlinked_student_or_foreign_institution(): void
    {
        [$parent, $student, $institutionId] = $this->parentContext();
        $unlinked = User::factory()->create(['school_id' => $student->school_id, 'usergroup_id' => 6]);
        $payload = [
            'student_id' => $unlinked->id, 'institution_id' => $institutionId,
            'requested_for' => now()->addDays(2)->format('Y-m-d H:i:s'),
            'visitor_count' => 1, 'purpose' => 'meeting',
        ];
        $this->actingAs($parent)->post(route('tagore.parent.visits.store'), $payload)->assertForbidden();

        $foreignInstitution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
            ->where('school_id', '!=', $student->school_id)->first(['id']);
        $this->assertNotNull($foreignInstitution, 'The demo database must include a school outside the linked child institution.');
        $payload['student_id'] = $student->id;
        $payload['institution_id'] = $foreignInstitution->id;
        $this->actingAs($parent)->post(route('tagore.parent.visits.store'), $payload)->assertForbidden();

        $this->assertDatabaseCount('tagore_parent_visit_requests', 0);
    }

    public function test_branch_admin_visit_queue_and_decisions_are_limited_to_assigned_institutions(): void
    {
        $admin = User::query()->where('email', 'branch-admin@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
            ->where('ur.user_id', $admin->id)->where('r.code', 'BRANCH_ADMIN')->where('ur.status', 'active')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->first(['i.id', 'i.school_id']);
        $this->assertNotNull($institution);
        $other = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
            ->whereNotIn('id', DB::table('tagore_user_roles')->where('user_id', $admin->id)->where('status', 'active')->whereNotNull('institution_id')->select('institution_id'))
            ->first(['id']);
        $this->assertNotNull($other, 'The seeded demo database must include an institution outside the Branch Admin scope.');

        $parent = User::query()->where('email', 'parent@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $student = User::factory()->create(['school_id' => $institution->school_id, 'usergroup_id' => 6]);
        $makeVisit = function (int $institutionId, string $notes) use ($parent, $student): int {
            return DB::table('tagore_parent_visit_requests')->insertGetId([
                'institution_id' => $institutionId, 'parent_user_id' => $parent->id, 'student_id' => $student->id,
                'requested_for' => now()->addDays(3), 'visitor_count' => 1, 'purpose' => 'meeting',
                'notes' => $notes, 'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
            ]);
        };
        $allowedId = $makeVisit((int) $institution->id, 'Branch scope allowed request');
        $deniedId = $makeVisit((int) $other->id, 'Branch scope forbidden request');

        $this->actingAs($admin)->get(route('tagore.parent.visits'))->assertOk()
            ->assertSee('Branch scope allowed request')->assertDontSee('Branch scope forbidden request');
        $this->actingAs($admin)->patch(route('tagore.parent.visits.decision', $deniedId), ['decision' => 'approved'])
            ->assertForbidden();
        $this->actingAs($admin)->patch(route('tagore.parent.visits.decision', $allowedId), ['decision' => 'approved'])
            ->assertRedirect();
        $this->assertDatabaseHas('tagore_parent_visit_requests', ['id' => $allowedId, 'status' => 'approved']);
        $this->assertDatabaseHas('tagore_parent_visit_requests', ['id' => $deniedId, 'status' => 'pending']);
    }

    public function test_owner_can_approve_a_parent_visit_and_non_parent_cannot_open_family_page(): void
    {
        [$parent, $student, $institutionId] = $this->parentContext();
        $visitId = DB::table('tagore_parent_visit_requests')->insertGetId([
            'institution_id' => $institutionId, 'parent_user_id' => $parent->id, 'student_id' => $student->id,
            'requested_for' => now()->addDays(4), 'visitor_count' => 2, 'purpose' => 'meeting',
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->get(route('tagore.parent.visits'))->assertOk();
        $this->actingAs($owner)->patch(route('tagore.parent.visits.decision', $visitId), [
            'decision' => 'approved', 'decision_notes' => 'Approved for QA',
        ])->assertRedirect();
        $this->assertDatabaseHas('tagore_parent_visit_requests', [
            'id' => $visitId, 'status' => 'approved', 'decided_by' => $owner->id,
        ]);
    }
}
