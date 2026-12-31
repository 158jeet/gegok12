<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreHostelDailyCloseTest extends TestCase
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
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)->where('status', 'active')->firstOrFail();
        return [$owner, $institution];
    }

    public function test_daily_close_requires_all_attestations_and_records_auditable_snapshot_once(): void
    {
        [$owner, $institution] = $this->fixture();
        $student = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'Daily Close QA Resident',
            'email' => 'daily-close-' . bin2hex(random_bytes(5)) . '@example.invalid',
        ]);
        $room = DB::table('tagore_hostel_rooms')->insertGetId([
            'institution_id' => $institution->id, 'hostel_name' => 'Daily Close QA', 'room_no' => 'DC-01',
            'beds' => 1, 'fee' => 0, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_hostel_allocations')->insert([
            'room_id' => $room, 'student_id' => $student->id, 'bed_no' => '1',
            'check_in' => today()->toDateString(), 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach (['morning', 'evening', 'night'] as $session) {
            DB::table('tagore_hostel_roll_calls')->insert([
                'institution_id' => $institution->id, 'student_id' => $student->id,
                'attendance_date' => today()->toDateString(), 'session' => $session, 'status' => 'present',
                'marked_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $payload = [
            'institution_id' => $institution->id, 'close_date' => today()->toDateString(),
            'attendance_reviewed' => '1', 'outpasses_reviewed' => '1', 'incidents_reviewed' => '1',
            'laundry_reviewed' => '1', 'hygiene_checked' => '1', 'hygiene_evidence' => 'Kitchen and dining hall inspected; washrooms cleaned and supplies replenished.', 'exceptions_and_actions' => '',
        ];
        $this->actingAs($owner)->post(route('tagore.hostel.daily-close.store'), $payload)
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_hostel_daily_closes', [
            'institution_id' => $institution->id, 'close_date' => today()->toDateString(),
            'active_residents' => 1, 'roll_call_expected' => 3, 'roll_call_recorded' => 3,
            'closed_by' => $owner->id,
        ]);
        $this->assertDatabaseHas('tagore_hostel_events', [
            'institution_id' => $institution->id, 'actor_user_id' => $owner->id,
            'event_type' => 'HOSTEL_DAILY_CLOSE_RECORDED',
        ]);
        $this->actingAs($owner)->get(route('tagore.hostel.daily-close.index', ['institution_id' => $institution->id]))
            ->assertOk()
            ->assertSee('Recent daily closes')
            ->assertSee('View evidence')
            ->assertSee('Kitchen and dining hall inspected; washrooms cleaned and supplies replenished.')
            ->assertSee('No outstanding exceptions were recorded.')
            ->assertSee('Attendance reviewed: Yes')
            ->assertSee('Hygiene checked: Yes');
        $this->actingAs($owner)->post(route('tagore.hostel.daily-close.store'), $payload)->assertStatus(409);
    }

    public function test_daily_close_requires_exception_notes_when_operating_gaps_remain(): void
    {
        [$owner, $institution] = $this->fixture();
        DB::table('tagore_hostel_incidents')->insert([
            'institution_id' => $institution->id,
            'student_id' => null,
            'incident_at' => now(),
            'category' => 'daily-close-qa',
            'severity' => 'medium',
            'description' => 'Open incident for daily close exception test.',
            'status' => 'open',
            'reported_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $payload = [
            'institution_id' => $institution->id, 'close_date' => today()->toDateString(),
            'attendance_reviewed' => '1', 'outpasses_reviewed' => '1', 'incidents_reviewed' => '1',
            'laundry_reviewed' => '1', 'hygiene_checked' => '1',
            'hygiene_evidence' => 'Kitchen and dining hall inspected; washrooms cleaned and supplies replenished.',
        ];
        $this->actingAs($owner)->from(route('tagore.hostel.daily-close.index', ['institution_id' => $institution->id, 'close_date' => today()->toDateString()]))->post(route('tagore.hostel.daily-close.store'), $payload)
            ->assertRedirect(route('tagore.hostel.daily-close.index', ['institution_id' => $institution->id, 'close_date' => today()->toDateString()]))
            ->assertSessionHasErrors('exceptions_and_actions');
        $this->assertDatabaseMissing('tagore_hostel_daily_closes', [
            'institution_id' => $institution->id, 'close_date' => today()->toDateString(),
        ]);
    }

    public function test_only_the_ticket_resident_can_acknowledge_a_returned_laundry_handover(): void
    {
        [$owner, $institution] = $this->fixture();
        $student = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6,
            'name' => 'Laundry QA Resident', 'email' => 'laundry-ack-' . bin2hex(random_bytes(5)) . '@example.invalid',
        ]);
        $ticket = DB::table('tagore_hostel_laundry_tickets')->insertGetId([
            'institution_id' => $institution->id, 'student_id' => $student->id,
            'ticket_no' => 'LND-QA-' . strtoupper(bin2hex(random_bytes(4))),
            'items_summary' => 'Uniform set', 'item_count' => 2, 'status' => 'returned',
            'collected_at' => now()->subDay(), 'returned_at' => now(),
            'recorded_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherStudent = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6,
            'name' => 'Other Laundry QA Resident', 'email' => 'other-laundry-ack-' . bin2hex(random_bytes(5)) . '@example.invalid',
        ]);
        $this->actingAs($owner)->post(route('tagore.hostel.laundry.acknowledge', $ticket))->assertForbidden();
        $this->actingAs($otherStudent)->post(route('tagore.hostel.laundry.acknowledge', $ticket))->assertNotFound();
        $this->actingAs($student)->get(route('tagore.hostel.my-laundry'))->assertOk()->assertSee('My hostel laundry');
        $this->actingAs($student)->post(route('tagore.hostel.laundry.acknowledge', $ticket))->assertRedirect();
        $this->assertDatabaseHas('tagore_hostel_laundry_tickets', [
            'id' => $ticket, 'resident_acknowledged_by' => $student->id,
        ]);
        $this->assertNotNull(DB::table('tagore_hostel_laundry_tickets')->where('id', $ticket)->value('resident_acknowledged_at'));
        $this->actingAs($student)->post(route('tagore.hostel.laundry.acknowledge', $ticket))->assertStatus(409);
    }
}
