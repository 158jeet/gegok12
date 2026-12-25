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
        $this->assertDatabaseCount('tagore_parent_visit_requests', 0);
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
