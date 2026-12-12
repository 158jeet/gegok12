<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreTransportVehicleCheckTest extends TestCase
{
    use RefreshDatabase;

    private function fixture(): array
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $vehicleId = DB::table('tagore_transport_vehicles')->insertGetId([
            'institution_id' => $institution->id,
            'registration_no' => 'QA-' . Str::upper(Str::random(7)),
            'vehicle_type' => 'bus',
            'capacity' => 40,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return [$owner, $institution, $vehicleId];
    }

    public function test_owner_can_record_vehicle_compliance_and_resolve_audited_breakdown_work(): void
    {
        [$owner, $institution, $vehicleId] = $this->fixture();

        $this->actingAs($owner)->get(route('tagore.transport.index'))
            ->assertOk()->assertSeeText('Vehicle compliance & maintenance');

        $this->actingAs($owner)->post(route('tagore.transport.vehicle-checks.store'), [
            'institution_id' => $institution->id,
            'vehicle_id' => $vehicleId,
            'check_type' => 'insurance',
            'reference_no' => 'QA-INS-' . Str::upper(Str::random(5)),
            'valid_until' => today()->addDays(10)->toDateString(),
            'notes' => 'Insurance renewal due within the next thirty days.',
        ])->assertRedirect()->assertSessionHas('success');

        $insurance = DB::table('tagore_transport_vehicle_checks')->where('vehicle_id', $vehicleId)
            ->where('check_type', 'insurance')->firstOrFail();
        $this->assertSame('due', $insurance->status);

        $this->actingAs($owner)->post(route('tagore.transport.vehicle-checks.store'), [
            'institution_id' => $institution->id,
            'vehicle_id' => $vehicleId,
            'check_type' => 'breakdown',
            'due_at' => today()->addDay()->toDateString(),
            'notes' => 'Brake inspection and repair required before next dispatch.',
        ])->assertRedirect()->assertSessionHas('success');

        $breakdown = DB::table('tagore_transport_vehicle_checks')->where('vehicle_id', $vehicleId)
            ->where('check_type', 'breakdown')->firstOrFail();
        $this->assertSame('open', $breakdown->status);

        $this->actingAs($owner)->patch(route('tagore.transport.vehicle-checks.update', $breakdown->id), [
            'status' => 'in_progress',
            'notes' => 'Vehicle taken out of service; repair work started.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($owner)->patch(route('tagore.transport.vehicle-checks.update', $breakdown->id), [
            'status' => 'resolved',
            'notes' => 'Brake system inspected and repair completed.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('tagore_transport_vehicle_checks', [
            'id' => $breakdown->id,
            'status' => 'resolved',
            'resolved_by' => $owner->id,
        ]);
        $this->assertDatabaseHas('tagore_audit_events', [
            'user_id' => $owner->id,
            'institution_id' => $institution->id,
            'action' => 'TRANSPORT_MAINTENANCE_STATUS_CHANGED',
            'entity_id' => $breakdown->id,
        ]);
    }

    public function test_vehicle_check_rejects_foreign_institution_vehicle_and_missing_compliance_evidence(): void
    {
        [$owner, $institution, $vehicleId] = $this->fixture();
        $foreignInstitution = DB::table('tagore_institutions')->where('status', 'active')
            ->whereNull('deleted_at')->where('school_id', '!=', $institution->school_id)->first();

        if (!$foreignInstitution) {
            $this->markTestSkipped('A second active institution is required for the vehicle isolation assertion.');
        }

        $foreignVehicleId = DB::table('tagore_transport_vehicles')->insertGetId([
            'institution_id' => $foreignInstitution->id,
            'registration_no' => 'QA-' . Str::upper(Str::random(7)),
            'vehicle_type' => 'bus',
            'capacity' => 30,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('tagore.transport.vehicle-checks.store'), [
            'institution_id' => $institution->id,
            'vehicle_id' => $foreignVehicleId,
            'check_type' => 'fitness',
            'reference_no' => 'QA-FOREIGN',
            'valid_until' => today()->addYear()->toDateString(),
            'notes' => 'Must not attach another institution vehicle.',
        ])->assertStatus(422);

        $this->actingAs($owner)->post(route('tagore.transport.vehicle-checks.store'), [
            'institution_id' => $institution->id,
            'vehicle_id' => $vehicleId,
            'check_type' => 'insurance',
            'notes' => 'Missing reference and validity date.',
        ])->assertStatus(422);

        $this->assertDatabaseMissing('tagore_transport_vehicle_checks', [
            'institution_id' => $institution->id,
            'vehicle_id' => $foreignVehicleId,
        ]);
    }
}
