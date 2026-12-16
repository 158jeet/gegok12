<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\FeeService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreFeeDiscountRequestTest extends TestCase
{
    private ?array $fixture = null;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        $this->fixture = $this->makeFixture();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_teacher_request_requires_independent_approval_and_updates_all_fee_ledgers(): void
    {
        ['owner' => $owner, 'teacher' => $teacher, 'student' => $student, 'obligationId' => $obligationId] = $this->fixture;

        $this->actingAs($teacher)->post(route('tagore.fees.discount-requests.store'), [
            'fee_obligation_id' => $obligationId,
            'requested_amount' => 30.00,
            'reason' => 'Family has a documented financial hardship.',
        ])->assertRedirect();

        $requestRow = DB::table('tagore_fee_discount_requests')
            ->where('fee_obligation_id', $obligationId)->firstOrFail();

        $this->assertSame('pending', $requestRow->status);
        $this->assertEquals(100.00, (float) DB::table('tagore_fee_obligations')->where('id', $obligationId)->value('outstanding_amount'));
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $owner->id, 'read_at' => null]);
        $managerNotification = DB::table('notifications')->where('notifiable_id', $owner->id)->latest('created_at')->firstOrFail();
        $managerPayload = json_decode($managerNotification->data, true)['data'];
        $this->assertSame('Fee discount approval requested', $managerPayload['title']);
        $this->assertStringContainsString('Discount Request Student', $managerPayload['message']);

        $this->actingAs($teacher)->get(route('tagore.fees.discount-requests.index'))
            ->assertOk()->assertSee('My submitted requests')->assertSee('Discount Request Student');
        $this->actingAs($owner)->get(route('tagore.fees.discount-requests.index'))
            ->assertOk()->assertSee('Institution approval queue');

        $this->actingAs($owner)->patch(route('tagore.fees.discount-requests.decision', $requestRow->id), [
            'decision' => 'approved',
            'approved_amount' => 25.00,
            'decision_note' => 'Approved after principal review.',
        ])->assertRedirect();

        $this->assertDatabaseHas('tagore_fee_discount_requests', [
            'id' => $requestRow->id,
            'status' => 'approved',
            'requested_amount' => '30.00',
            'approved_amount' => '25.00',
            'decided_by' => $owner->id,
        ]);

        $this->assertDatabaseHas('tagore_fee_obligations', [
            'id' => $obligationId,
            'student_id' => $student->id,
            'gross_amount' => '100.00',
            'discount_amount' => '25.00',
            'net_amount' => '75.00',
            'paid_amount' => '0.00',
            'outstanding_amount' => '75.00',
            'status' => 'pending',
        ]);

        $firstLine = DB::table('tagore_fee_obligation_items')->where('fee_obligation_id', $obligationId)->orderBy('id')->first();
        $this->assertEquals(25.00, (float) $firstLine->discount_amount);
        $this->assertEquals(35.00, (float) $firstLine->outstanding_amount);

        $this->assertDatabaseHas('tagore_fee_installments', [
            'fee_obligation_id' => $obligationId,
            'amount' => '75.00',
            'outstanding_amount' => '75.00',
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('tagore_fee_discount_request_events', [
            'request_id' => $requestRow->id,
            'event_type' => 'requested',
            'actor_id' => $teacher->id,
            'to_status' => 'pending',
        ]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $teacher->id, 'read_at' => null]);
        $teacherNotification = DB::table('notifications')->where('notifiable_id', $teacher->id)->latest('created_at')->firstOrFail();
        $teacherPayload = json_decode($teacherNotification->data, true)['data'];
        $this->assertSame('Fee discount request approved', $teacherPayload['title']);
        $this->assertDatabaseHas('tagore_fee_discount_request_events', [
            'request_id' => $requestRow->id,
            'event_type' => 'approved',
            'actor_id' => $owner->id,
            'to_status' => 'approved',
            'amount' => '25.00',
        ]);
        $this->assertDatabaseHas('tagore_audit_events', [
            'user_id' => $teacher->id,
            'action' => 'FEE_DISCOUNT_REQUESTED',
            'entity_type' => 'tagore_fee_discount_requests',
            'entity_id' => $requestRow->id,
        ]);
        $this->assertDatabaseHas('tagore_audit_events', [
            'user_id' => $owner->id,
            'action' => 'FEE_DISCOUNT_APPROVED',
            'entity_type' => 'tagore_fee_discount_requests',
            'entity_id' => $requestRow->id,
        ]);
        $this->assertDatabaseHas('tagore_audit_events', [
            'user_id' => $owner->id,
            'action' => 'FEE_DISCOUNT_APPLIED',
            'entity_type' => 'tagore_fee_obligations',
            'entity_id' => $obligationId,
        ]);
    }

    public function test_teacher_cannot_request_for_unassigned_student_or_decide_own_request(): void
    {
        ['owner' => $owner, 'teacher' => $teacher, 'student' => $student, 'obligationId' => $obligationId, 'institution' => $institution] = $this->fixture;

        $unassigned = User::factory()->create([
            'name' => 'Unassigned fee student',
            'email' => 'unassigned-discount-' . bin2hex(random_bytes(4)) . '@example.invalid',
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
        ]);
        $unassignedObligation = app(FeeService::class)->createObligation(
            (int) $unassigned->id,
            (int) $institution->id,
            ['gross_amount' => 50, 'items' => [['fee_head' => 'Tuition', 'code' => 'UNASSIGNED', 'gross_amount' => 50]]],
            (int) $owner->id,
        );

        $this->actingAs($teacher)->post(route('tagore.fees.discount-requests.store'), [
            'fee_obligation_id' => $unassignedObligation,
            'requested_amount' => 10,
            'reason' => 'Request for a student outside my assigned class.',
        ])->assertForbidden();

        $this->actingAs($teacher)->post(route('tagore.fees.discount-requests.store'), [
            'fee_obligation_id' => $obligationId,
            'requested_amount' => 10,
            'reason' => 'Request that must be decided by another manager.',
        ])->assertRedirect();

        $requestRow = DB::table('tagore_fee_discount_requests')->where('fee_obligation_id', $obligationId)->firstOrFail();

        $this->actingAs($teacher)->patch(route('tagore.fees.discount-requests.decision', $requestRow->id), [
            'decision' => 'approved',
            'approved_amount' => 10,
        ])->assertForbidden();

        $this->assertDatabaseHas('tagore_fee_discount_requests', [
            'id' => $requestRow->id,
            'status' => 'pending',
            'decided_by' => null,
        ]);
    }

    public function test_pending_requests_cannot_overcommit_outstanding_balance(): void
    {
        ['teacher' => $teacher, 'obligationId' => $obligationId] = $this->fixture;

        $this->actingAs($teacher)->post(route('tagore.fees.discount-requests.store'), [
            'fee_obligation_id' => $obligationId,
            'requested_amount' => 70,
            'reason' => 'First request against the current outstanding balance.',
        ])->assertRedirect();

        $this->actingAs($teacher)->post(route('tagore.fees.discount-requests.store'), [
            'fee_obligation_id' => $obligationId,
            'requested_amount' => 40,
            'reason' => 'Second request must not overcommit the same obligation.',
        ])->assertSessionHasErrors('requested_amount');

        $this->assertSame(1, DB::table('tagore_fee_discount_requests')->where('fee_obligation_id', $obligationId)->count());
    }

    private function makeFixture(): array
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')
            ->where('school_id', $owner->school_id)
            ->where('status', 'active')
            ->firstOrFail();

        $teacher = User::factory()->create([
            'name' => 'Discount Request Teacher',
            'email' => 'discount-teacher-' . bin2hex(random_bytes(4)) . '@example.invalid',
            'school_id' => $institution->school_id,
            'usergroup_id' => 5,
        ]);
        $teacherRole = DB::table('tagore_roles')->where('code', 'TEACHER')->firstOrFail();
        DB::table('tagore_user_roles')->insert([
            'user_id' => $teacher->id,
            'role_id' => $teacherRole->id,
            'institution_id' => $institution->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $student = User::factory()->create([
            'name' => 'Discount Request Student',
            'email' => 'discount-student-' . bin2hex(random_bytes(4)) . '@example.invalid',
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
        ]);

        $academicYear = DB::table('academic_years')->where('school_id', $institution->school_id)->firstOrFail();
        $standard = DB::table('standards')->firstOrFail();
        $section = DB::table('sections')->firstOrFail();

        $standardLinkId = DB::table('standards_link')->insertGetId([
            'school_id' => $institution->school_id,
            'academic_year_id' => $academicYear->id,
            'class_teacher_id' => $teacher->id,
            'standard_id' => $standard->id,
            'section_id' => $section->id,
            'no_of_students' => 1,
            'stream' => null,
            'status' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('student_academics')->insert([
            'school_id' => $institution->school_id,
            'academic_year_id' => $academicYear->id,
            'user_id' => $student->id,
            'standardLink_id' => $standardLinkId,
            'roll_number' => 'QA-' . $student->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $obligationId = app(FeeService::class)->createObligation(
            (int) $student->id,
            (int) $institution->id,
            [
                'frequency' => 'one_time',
                'gross_amount' => 100.00,
                'items' => [
                    ['fee_head' => 'Tuition', 'code' => 'QA-TUITION', 'gross_amount' => 60.00],
                    ['fee_head' => 'Activity', 'code' => 'QA-ACTIVITY', 'gross_amount' => 40.00],
                ],
            ],
            (int) $owner->id,
        );

        return compact('owner', 'institution', 'teacher', 'student', 'obligationId');
    }
}
