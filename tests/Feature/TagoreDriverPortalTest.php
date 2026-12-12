<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreDriverPortalTest extends TestCase
{
    use RefreshDatabase;

    private function assignedTrip(User $driver, object $institution, User $student, string $status = 'planned'): int
    {
        $routeId = DB::table('tagore_transport_routes')->insertGetId([
            'institution_id' => $institution->id,
            'academic_year_id' => null,
            'route_code' => 'QA-'.Str::upper(Str::random(6)),
            'route_name' => 'QA Driver Route',
            'annual_amount' => 0,
            'name' => 'QA Driver Route',
            'stops_json' => json_encode([['name' => 'School Gate'], ['name' => 'Main Stop']]),
            'estimated_minutes' => 45,
            'fee' => 0,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $vehicleId = DB::table('tagore_transport_vehicles')->insertGetId([
            'institution_id' => $institution->id,
            'registration_no' => 'QA-'.Str::upper(Str::random(6)),
            'vehicle_type' => 'bus',
            'capacity' => 40,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $driverId = DB::table('tagore_transport_drivers')->insertGetId([
            'institution_id' => $institution->id,
            'user_id' => $driver->id,
            'license_no' => 'QA-LIC-'.Str::upper(Str::random(5)),
            'license_expiry' => now()->addYear()->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tagore_transport_assignments')->insert([
            'student_id' => $student->id,
            'route_id' => $routeId,
            'institution_id' => $institution->id,
            'academic_year_id' => null,
            'annual_fee' => 0,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return (int) DB::table('tagore_transport_trips')->insertGetId([
            'institution_id' => $institution->id,
            'route_id' => $routeId,
            'vehicle_id' => $vehicleId,
            'driver_id' => $driverId,
            'status' => $status,
            'started_at' => $status === 'active' ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_assigned_driver_can_start_trip_record_gps_boarding_and_complete_trip(): void
    {
        $driver = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $driver->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $student = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'QA Driver Student',
            'email' => 'driver-student-'.Str::lower(Str::random(8)).'@tagore-demo.local',
            'mobile_no' => '9'.random_int(100000000, 999999999),
        ]);
        $tripId = $this->assignedTrip($driver, $institution, $student);

        $this->actingAs($driver)->get(route('tagore.driver.index'))->assertOk()->assertSee('QA Driver Route');
        $this->actingAs($driver)->patch(route('tagore.driver.trips.start', $tripId))
            ->assertRedirect(route('tagore.driver.trips.show', $tripId))->assertSessionHas('success');
        $this->actingAs($driver)->get(route('tagore.driver.trips.show', $tripId))
            ->assertOk()->assertSee('QA Driver Student')->assertSee('School Gate');

        $this->actingAs($driver)->postJson(route('tagore.driver.trips.location', $tripId), [
            'latitude' => 28.1234567, 'longitude' => 75.1234567, 'accuracy_m' => 12, 'speed_kmh' => 20,
        ])->assertOk()->assertJsonPath('ok', true);
        $this->assertDatabaseHas('tagore_transport_gps_events', [
            'trip_id' => $tripId, 'latitude' => 28.1234567, 'longitude' => 75.1234567,
        ]);

        $this->actingAs($driver)->post(route('tagore.driver.trips.boarding', $tripId), [
            'student_id' => $student->id, 'event_type' => 'deboarded',
        ])->assertStatus(422);
        $this->actingAs($driver)->post(route('tagore.driver.trips.boarding', $tripId), [
            'student_id' => $student->id, 'event_type' => 'boarded',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_transport_boardings', [
            'trip_id' => $tripId, 'student_id' => $student->id, 'event_type' => 'boarded',
            'method' => 'driver_portal', 'recorded_by' => $driver->id,
        ]);
        $this->actingAs($driver)->post(route('tagore.driver.trips.boarding', $tripId), [
            'student_id' => $student->id, 'event_type' => 'boarded',
        ])->assertStatus(409);
        $this->actingAs($driver)->post(route('tagore.driver.trips.boarding', $tripId), [
            'student_id' => $student->id, 'event_type' => 'deboarded',
        ])->assertRedirect()->assertSessionHas('success');
        $this->actingAs($driver)->post(route('tagore.driver.trips.boarding', $tripId), [
            'student_id' => $student->id, 'event_type' => 'deboarded',
        ])->assertStatus(422);

        $this->actingAs($driver)->patch(route('tagore.driver.trips.complete', $tripId))
            ->assertRedirect(route('tagore.driver.index'))->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_transport_trips', [
            'id' => $tripId, 'status' => 'completed',
        ]);
    }

    public function test_user_without_an_active_driver_assignment_cannot_open_driver_portal_or_trip(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $student = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6,
            'name' => 'QA Scope Student', 'email' => 'driver-scope-'.Str::lower(Str::random(8)).'@tagore-demo.local',
            'mobile_no' => '8'.random_int(100000000, 999999999),
        ]);
        $tripId = $this->assignedTrip($owner, $institution, $student, 'active');

        $this->actingAs($teacher)->get(route('tagore.driver.index'))->assertForbidden();
        $this->actingAs($teacher)->get(route('tagore.driver.trips.show', $tripId))->assertForbidden();
    }

    public function test_transport_driver_registration_rejects_user_from_another_institution(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $foreignInstitution = DB::table('tagore_institutions')->where('status', 'active')
            ->whereNull('deleted_at')->where('school_id', '!=', $institution->school_id)->first();

        if (!$foreignInstitution) {
            $this->markTestSkipped('A second active institution is required for the driver isolation assertion.');
        }

        $foreignDriver = User::factory()->create([
            'school_id' => $foreignInstitution->school_id,
            'usergroup_id' => 5,
            'status' => 'active',
            'name' => 'QA Foreign Transport Driver',
            'email' => 'foreign-driver-'.Str::lower(Str::random(8)).'@tagore-demo.local',
        ]);

        $this->actingAs($owner)->post(route('tagore.transport.driver'), [
            'institution_id' => $institution->id,
            'user_id' => $foreignDriver->id,
            'license_no' => 'QA-FOREIGN-'.Str::upper(Str::random(5)),
            'license_expiry' => now()->addYear()->toDateString(),
        ])->assertStatus(422);

        $this->assertDatabaseMissing('tagore_transport_drivers', [
            'institution_id' => $institution->id,
            'user_id' => $foreignDriver->id,
        ]);
    }

    public function test_expired_transport_role_cannot_open_transport_workspace(): void
    {
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $teacher->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $transportRole = DB::table('tagore_roles')->where('code', 'TRANSPORT')->where('status', 'active')->firstOrFail();

        DB::table('tagore_user_roles')->insert([
            'user_id' => $teacher->id,
            'role_id' => $transportRole->id,
            'institution_id' => $institution->id,
            'status' => 'active',
            'start_date' => today()->subMonth()->toDateString(),
            'end_date' => today()->subDay()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($teacher)->get(route('tagore.transport.index'))->assertForbidden();
    }
    public function test_trip_start_boarding_and_completion_send_idempotent_in_app_notices_to_linked_parents(): void
    {
        $driver = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $driver->school_id)->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $student = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6, 'status' => 'active',
            'name' => 'QA Transport Alert Student', 'email' => 'transport-alert-student-'.Str::lower(Str::random(8)).'@tagore-demo.local',
        ]);
        $parent = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 7, 'status' => 'active',
            'name' => 'QA Transport Alert Parent', 'email' => 'transport-alert-parent-'.Str::lower(Str::random(8)).'@tagore-demo.local',
        ]);
        DB::table('tagore_parent_students')->insert([
            'parent_user_id' => $parent->id, 'student_id' => $student->id, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $tripId = $this->assignedTrip($driver, $institution, $student);

        $this->actingAs($driver)->patch(route('tagore.driver.trips.start', $tripId))->assertRedirect();
        $this->actingAs($driver)->post(route('tagore.driver.trips.boarding', $tripId), [
            'student_id' => $student->id, 'event_type' => 'boarded',
        ])->assertRedirect()->assertSessionHas('success');
        $this->actingAs($driver)->patch(route('tagore.driver.trips.complete', $tripId))->assertRedirect();

        $this->assertSame(3, DB::table('tagore_transport_trip_notices')->where('trip_id', $tripId)
            ->where('recipient_user_id', $parent->id)->count());
        $this->assertSame(3, DB::table('notifications')->where('notifiable_id', $parent->id)
            ->where('notifiable_type', \\App\\Models\\User::class)->count());
        app(\\App\\Services\\Tagore\\TransportTripNoticeService::class)->notify(
            $tripId, 'trip_completed', 'Transport trip completed', 'Duplicate retry must not create another notice.'
        );
        $this->assertSame(3, DB::table('tagore_transport_trip_notices')->where('trip_id', $tripId)
            ->where('recipient_user_id', $parent->id)->count());
    }

}
