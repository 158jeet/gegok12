<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreHostelOperationsTest extends TestCase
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

    public function test_owner_can_open_hostel_workspace_and_create_a_room(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')
            ->where('school_id', $owner->school_id)->where('status', 'active')->first();
        $this->assertNotNull($institution);

        $this->actingAs($owner)->get(route('tagore.hostel.index'))
            ->assertOk()
            ->assertSee('Hostel', false);

        $this->actingAs($owner)->post(route('tagore.hostel.rooms.store'), [
            'institution_id' => $institution->id,
            'hostel_name' => 'QA Hostel ' . bin2hex(random_bytes(3)),
            'room_no' => 'A-101',
            'beds' => 2,
            'fee' => 2500,
        ])->assertRedirect();

        $this->assertDatabaseHas('tagore_hostel_rooms', [
            'institution_id' => $institution->id,
            'room_no' => 'A-101',
            'beds' => 2,
            'fee' => 2500,
        ]);
    }

    public function test_room_capacity_and_institution_student_ownership_are_enforced(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')
            ->where('school_id', $owner->school_id)->where('status', 'active')->first();
        $this->assertNotNull($institution);

        $suffix = bin2hex(random_bytes(5));
        $roomId = DB::table('tagore_hostel_rooms')->insertGetId([
            'institution_id' => $institution->id,
            'hostel_name' => 'Capacity QA ' . $suffix,
            'room_no' => 'C-01',
            'beds' => 1,
            'fee' => 0,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $studentA = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'Hostel Capacity Student A',
            'email' => 'hostel-a-' . $suffix . '@tagore-demo.local',
        ]);
        $studentB = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'Hostel Capacity Student B',
            'email' => 'hostel-b-' . $suffix . '@tagore-demo.local',
        ]);

        $this->actingAs($owner)->post(route('tagore.hostel.allocations.store'), [
            'room_id' => $roomId,
            'student_id' => $studentA->id,
            'bed_no' => '1',
            'check_in' => today()->toDateString(),
        ])->assertRedirect();

        $this->actingAs($owner)->post(route('tagore.hostel.allocations.store'), [
            'room_id' => $roomId,
            'student_id' => $studentB->id,
            'bed_no' => '2',
            'check_in' => today()->toDateString(),
        ])->assertStatus(422);

        $this->assertSame(1, DB::table('tagore_hostel_allocations')->where('room_id', $roomId)->count());
    }

    public function test_student_cannot_be_allocated_to_a_different_institution_hostel(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')
            ->where('school_id', $owner->school_id)->where('status', 'active')->first();
        $this->assertNotNull($institution);

        $otherInstitution = DB::table('tagore_institutions')
            ->where('status', 'active')->where('school_id', '!=', $institution->school_id)->first();

        if (!$otherInstitution) {
            $suffix = bin2hex(random_bytes(5));
            $foreignSchoolId = DB::table('schools')->insertGetId([
                'name' => 'Hostel QA Foreign School ' . $suffix,
                'email' => 'hostel-foreign-school-' . $suffix . '@tagore-demo.local',
                'status' => 1,
                'slug' => 'hostel-foreign-' . $suffix,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $otherInstitutionId = DB::table('tagore_institutions')->insertGetId([
                'tagore_group_id' => $institution->tagore_group_id,
                'school_id' => $foreignSchoolId,
                'code' => 'HOSTEL-QA-' . strtoupper($suffix),
                'display_name' => 'Hostel QA Foreign Institution',
                'type' => 'school',
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $otherInstitution = (object) ['id' => $otherInstitutionId, 'school_id' => $foreignSchoolId];
        }

        $roomId = DB::table('tagore_hostel_rooms')->insertGetId([
            'institution_id' => $institution->id,
            'hostel_name' => 'Scope QA',
            'room_no' => 'S-01',
            'beds' => 2,
            'fee' => 0,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $foreignStudent = User::factory()->create([
            'school_id' => $otherInstitution->school_id,
            'usergroup_id' => 6,
            'name' => 'Foreign Hostel Student',
            'email' => 'hostel-foreign-' . bin2hex(random_bytes(5)) . '@tagore-demo.local',
        ]);

        $this->actingAs($owner)->post(route('tagore.hostel.allocations.store'), [
            'room_id' => $roomId,
            'student_id' => $foreignStudent->id,
            'bed_no' => '1',
            'check_in' => today()->toDateString(),
        ])->assertStatus(422);

        $this->assertDatabaseMissing('tagore_hostel_allocations', [
            'room_id' => $roomId,
            'student_id' => $foreignStudent->id,
        ]);
    }

    public function test_mess_laundry_incident_and_maintenance_actions_write_auditable_events(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')
            ->where('school_id', $owner->school_id)->where('status', 'active')->first();
        $student = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'Hostel Audit Student',
            'email' => 'hostel-audit-' . bin2hex(random_bytes(5)) . '@tagore-demo.local',
        ]);
        $roomId = DB::table('tagore_hostel_rooms')->insertGetId([
            'institution_id' => $institution->id,
            'hostel_name' => 'Audit QA',
            'room_no' => 'AUD-01',
            'beds' => 2,
            'fee' => 0,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tagore_hostel_allocations')->insert([
            'room_id' => $roomId,
            'student_id' => $student->id,
            'bed_no' => '1',
            'check_in' => today()->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('tagore.hostel.mess.menu'), [
            'institution_id' => $institution->id,
            'menu_date' => today()->toDateString(),
            'meal_slot' => 'dinner',
            'menu' => 'Dal, rice, vegetables and curd',
        ])->assertRedirect();

        $this->actingAs($owner)->post(route('tagore.hostel.mess.attendance'), [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'meal_date' => today()->toDateString(),
            'meal_slot' => 'dinner',
            'status' => 'taken',
        ])->assertRedirect();

        $this->actingAs($owner)->post(route('tagore.hostel.laundry.store'), [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'items_summary' => 'Uniform and bedsheet',
            'item_count' => 3,
        ])->assertRedirect();

        $this->actingAs($owner)->post(route('tagore.hostel.incidents.store'), [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'incident_at' => now()->toDateTimeString(),
            'category' => 'Safety',
            'severity' => 'medium',
            'description' => 'Synthetic hostel incident record.',
        ])->assertRedirect();

        $this->actingAs($owner)->post(route('tagore.hostel.maintenance.store'), [
            'institution_id' => $institution->id,
            'room_id' => $roomId,
            'category' => 'Electrical',
            'priority' => 'normal',
            'description' => 'Synthetic room maintenance request.',
        ])->assertRedirect();

        foreach (['MESS_MENU_PUBLISHED', 'MEAL_ATTENDANCE_RECORDED', 'LAUNDRY_TICKET_CREATED', 'INCIDENT_REPORTED', 'MAINTENANCE_REPORTED'] as $eventType) {
            $this->assertDatabaseHas('tagore_hostel_events', [
                'institution_id' => $institution->id,
                'actor_user_id' => $owner->id,
                'event_type' => $eventType,
            ]);
        }
    }

    public function test_roll_call_is_upserted_and_outpass_requires_independent_approval(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $warden = User::factory()->create([
            'school_id' => $owner->school_id,
            'name' => 'Hostel QA Warden',
            'email' => 'hostel-warden-' . bin2hex(random_bytes(5)) . '@tagore-demo.local',
        ]);
        $wardenRoleId = DB::table('tagore_roles')->where('code', 'WARDEN')->value('id');
        $this->assertNotNull($wardenRoleId);
        DB::table('tagore_user_roles')->insert([
            'user_id' => $warden->id,
            'role_id' => $wardenRoleId,
            'institution_id' => DB::table('tagore_institutions')->where('school_id', $owner->school_id)->where('status', 'active')->value('id'),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $institution = DB::table('tagore_institutions')
            ->where('school_id', $owner->school_id)->where('status', 'active')->first();
        $this->assertNotNull($institution);

        $suffix = bin2hex(random_bytes(5));
        $student = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'Hostel Workflow Student',
            'email' => 'hostel-workflow-' . $suffix . '@tagore-demo.local',
        ]);
        $roomId = DB::table('tagore_hostel_rooms')->insertGetId([
            'institution_id' => $institution->id,
            'hostel_name' => 'Workflow QA',
            'room_no' => 'W-01',
            'beds' => 2,
            'fee' => 0,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $allocationId = DB::table('tagore_hostel_allocations')->insertGetId([
            'room_id' => $roomId,
            'student_id' => $student->id,
            'bed_no' => '1',
            'check_in' => today()->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $rollCall = [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'attendance_date' => today()->toDateString(),
            'session' => 'night',
            'status' => 'present',
        ];
        $this->actingAs($owner)->post(route('tagore.hostel.roll-call.store'), $rollCall)->assertRedirect();
        $this->actingAs($owner)->post(route('tagore.hostel.roll-call.store'), array_merge($rollCall, ['status' => 'late']))->assertRedirect();
        $this->assertSame(1, DB::table('tagore_hostel_roll_calls')->where('student_id', $student->id)->where('attendance_date', today()->toDateString())->count());
        $this->assertDatabaseHas('tagore_hostel_roll_calls', [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'session' => 'night',
            'status' => 'late',
        ]);

        $this->actingAs($owner)->post(route('tagore.hostel.outpasses.store'), [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'purpose' => 'Home visit',
            'reason' => 'Synthetic workflow test',
            'departure_at' => now()->addHour()->toDateTimeString(),
            'expected_return_at' => now()->addHours(5)->toDateTimeString(),
        ])->assertRedirect();

        $outpass = DB::table('tagore_hostel_outpasses')->where('student_id', $student->id)->first();
        $this->assertNotNull($outpass);

        $this->actingAs($owner)->patch(route('tagore.hostel.outpasses.decision', $outpass->id), [
            'decision' => 'approved',
        ])->assertStatus(422);

        $this->actingAs($warden)->patch(route('tagore.hostel.outpasses.decision', $outpass->id), [
            'decision' => 'approved',
            'decision_notes' => 'Approved by institution principal.',
        ])->assertRedirect();

        $this->assertDatabaseHas('tagore_hostel_outpasses', [
            'id' => $outpass->id,
            'status' => 'approved',
            'decided_by' => $warden->id,
        ]);
        $this->assertDatabaseHas('tagore_hostel_allocations', [
            'id' => $allocationId,
            'status' => 'active',
        ]);
    }

    public function test_monthly_hostel_fee_is_created_once_per_allocation_and_billing_period(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')
            ->where('school_id', $owner->school_id)->where('status', 'active')->first();
        $student = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'Hostel Fee Cycle Student',
            'email' => 'hostel-fee-' . bin2hex(random_bytes(5)) . '@tagore-demo.local',
        ]);
        $roomId = DB::table('tagore_hostel_rooms')->insertGetId([
            'institution_id' => $institution->id,
            'hostel_name' => 'Fee Cycle QA',
            'room_no' => 'F-01',
            'beds' => 1,
            'fee' => 2750,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $allocationId = DB::table('tagore_hostel_allocations')->insertGetId([
            'room_id' => $roomId,
            'student_id' => $student->id,
            'bed_no' => '1',
            'check_in' => today()->startOfMonth()->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        \\Illuminate\\Support\\Facades\\Artisan::call('tagore:hostel-fees:generate');
        \\Illuminate\\Support\\Facades\\Artisan::call('tagore:hostel-fees:generate');

        $this->assertSame(1, DB::table('tagore_hostel_fee_cycles')
            ->where('allocation_id', $allocationId)->whereDate('billing_period', today()->startOfMonth())->count());
        $cycle = DB::table('tagore_hostel_fee_cycles')->where('allocation_id', $allocationId)->first();
        $this->assertNotNull($cycle);
        $this->assertSame(2750.0, (float) $cycle->amount);
        $this->assertDatabaseHas('tagore_fee_obligations', [
            'id' => $cycle->fee_obligation_id,
            'student_id' => $student->id,
            'institution_id' => $institution->id,
            'gross_amount' => 2750,
            'outstanding_amount' => 2750,
        ]);
        $this->assertDatabaseHas('tagore_fee_obligation_items', [
            'fee_obligation_id' => $cycle->fee_obligation_id,
            'fee_head' => 'Hostel accommodation',
            'gross_amount' => 2750,
        ]);
    }

}
