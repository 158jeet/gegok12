<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreParentTransportTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_sees_live_transport_only_for_linked_children(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $studentId = (int) DB::table('tagore_parent_students')->where('parent_user_id', $parent->id)
            ->where('status', 'active')->value('student_id');
        $student = User::query()->whereKey($studentId)->where('usergroup_id', 6)->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $student->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $academicYearId = DB::table('student_academics')->where('user_id', $studentId)
            ->where('school_id', $student->school_id)->whereNull('deleted_at')->orderByDesc('id')->value('academic_year_id')
            ?: DB::table('academic_years')->where('school_id', $student->school_id)->whereNull('deleted_at')->value('id');

        $routeName = 'Parent QA Route ' . Str::upper(Str::random(5));
        $routeId = DB::table('tagore_transport_routes')->insertGetId([
            'institution_id' => $institution->id, 'academic_year_id' => $academicYearId,
            'route_code' => 'QA-' . Str::upper(Str::random(6)), 'route_name' => $routeName,
            'annual_amount' => 0, 'name' => $routeName,
            'stops_json' => json_encode([['name' => 'Main Gate'], ['name' => 'Central Stop']]),
            'estimated_minutes' => 35, 'fee' => 0, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $vehicleId = DB::table('tagore_transport_vehicles')->insertGetId([
            'institution_id' => $institution->id, 'registration_no' => 'QA-' . Str::upper(Str::random(7)),
            'vehicle_type' => 'bus', 'capacity' => 40, 'gps_device_id' => 'QA-GPS-' . Str::upper(Str::random(4)),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_transport_assignments')->updateOrInsert(
            ['student_id' => $studentId, 'academic_year_id' => $academicYearId],
            ['route_id' => $routeId, 'institution_id' => $institution->id, 'annual_fee' => 0, 'status' => 'active', 'created_at' => now(), 'updated_at' => now()]
        );
        $tripId = DB::table('tagore_transport_trips')->insertGetId([
            'institution_id' => $institution->id, 'route_id' => $routeId, 'vehicle_id' => $vehicleId,
            'status' => 'active', 'started_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_transport_gps_events')->insert([
            'trip_id' => $tripId, 'latitude' => 27.1234567, 'longitude' => 75.1234567,
            'speed_kmh' => 32.5, 'accuracy_m' => 5, 'recorded_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_transport_boardings')->insert([
            'trip_id' => $tripId, 'student_id' => $studentId, 'event_type' => 'boarded',
            'method' => 'manual', 'recorded_by' => $parent->id, 'recorded_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $unlinkedStudent = User::factory()->create([
            'name' => 'Unlinked Transport Student ' . Str::upper(Str::random(4)),
            'email' => 'unlinked-transport-' . Str::lower(Str::random(8)) . '@example.invalid',
            'school_id' => $student->school_id, 'usergroup_id' => 6,
        ]);
        DB::table('tagore_transport_assignments')->insert([
            'student_id' => $unlinkedStudent->id, 'route_id' => $routeId, 'institution_id' => $institution->id,
            'academic_year_id' => $academicYearId, 'annual_fee' => 0, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($parent)->get(route('tagore.parent.transport'))
            ->assertOk()->assertSee($student->name)->assertSee($routeName)
            ->assertSee('Trip active')->assertSee('Boarded')
            ->assertSee('27.123457')->assertSee('Open location on map')
            ->assertDontSee($unlinkedStudent->name);
    }

    public function test_non_parent_cannot_open_parent_transport_tracking(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->get(route('tagore.parent.transport'))->assertForbidden();
    }
}
