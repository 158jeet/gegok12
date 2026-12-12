<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Services\Tagore\TransportTripNoticeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DriverPortalController extends Controller
{
    public function index(Request $request): View
    {
        $drivers = $this->drivers($request);
        abort_unless($drivers->isNotEmpty(), 403, 'This account is not registered as an active transport driver.');

        $trips = DB::table('tagore_transport_trips as t')
            ->join('tagore_transport_routes as r', 'r.id', '=', 't.route_id')
            ->join('tagore_transport_vehicles as v', 'v.id', '=', 't.vehicle_id')
            ->whereIn('t.driver_id', $drivers->pluck('id'))
            ->orderByRaw("CASE WHEN t.status = 'active' THEN 0 WHEN t.status = 'planned' THEN 1 ELSE 2 END")
            ->orderByDesc('t.started_at')->orderByDesc('t.id')->limit(30)
            ->get(['t.id', 't.institution_id', 't.status', 't.started_at', 't.ended_at', 'r.name as route_name', 'r.stops_json', 'v.registration_no', 'v.vehicle_type']);

        return view('tagore.transport.driver', compact('drivers', 'trips'));
    }

    public function show(Request $request, int $tripId): View
    {
        $trip = $this->assignedTrip($request, $tripId);
        $students = DB::table('tagore_transport_assignments as a')
            ->join('users as u', 'u.id', '=', 'a.student_id')
            ->where('a.route_id', $trip->route_id)->where('a.institution_id', $trip->institution_id)->where('a.status', 'active')
            ->where('u.usergroup_id', 6)->where('u.status', 'active')->whereNull('u.deleted_at')
            ->orderBy('u.name')->get(['u.id', 'u.name', 'u.registration_number']);
        $boardings = DB::table('tagore_transport_boardings as b')
            ->join('users as u', 'u.id', '=', 'b.student_id')
            ->where('b.trip_id', $tripId)->orderByDesc('b.recorded_at')->limit(50)
            ->get(['b.id', 'b.event_type', 'b.method', 'b.recorded_at', 'u.name as student_name']);
        $lastGps = DB::table('tagore_transport_gps_events')->where('trip_id', $tripId)
            ->orderByDesc('recorded_at')->first();

        return view('tagore.transport.driver-trip', compact('trip', 'students', 'boardings', 'lastGps'));
    }

    public function start(Request $request, int $tripId)
    {
        $trip = $this->assignedTrip($request, $tripId);
        abort_unless($trip->status === 'planned', 422, 'Only a planned trip can be started.');
        abort_unless($trip->route_status === 'active' && $trip->vehicle_status === 'active', 422, 'The assigned route or vehicle is not active.');
        DB::transaction(function () use ($trip, $tripId, $request): void {
            // Lock the driver row so simultaneous start requests for two planned
            // trips cannot both pass the one-active-trip invariant.
            $driver = DB::table('tagore_transport_drivers')->where('id', $trip->driver_id)
                ->where('user_id', $request->user()->id)->where('status', 'active')
                ->lockForUpdate()->first();
            abort_unless($driver, 403);
            abort_if($driver->license_expiry && $driver->license_expiry < today()->toDateString(), 422,
                'Your driving licence has expired. Contact the transport in-charge before starting a trip.');
            abort_if(DB::table('tagore_transport_trips')->where('driver_id', $trip->driver_id)
                ->where('status', 'active')->where('id', '!=', $tripId)->lockForUpdate()->exists(), 422,
                'Another trip is already active for your driver account.');
            $updated = DB::table('tagore_transport_trips')->where('id', $tripId)->where('status', 'planned')->update([
                'status' => 'active', 'started_at' => now(), 'updated_at' => now(),
            ]);
            abort_unless($updated === 1, 409, 'The trip status changed. Refresh your trip list.');
        });
        app(TransportTripNoticeService::class)->notify($tripId, 'trip_started', 'Transport trip started', 'The assigned school transport trip has started.');
        return redirect()->route('tagore.driver.trips.show', $tripId)->with('success', 'Trip started. Keep student boarding and location records up to date.');
    }

    public function complete(Request $request, int $tripId)
    {
        $trip = $this->assignedTrip($request, $tripId);
        abort_unless($trip->status === 'active', 422, 'Only an active trip can be completed.');
        $updated = DB::table('tagore_transport_trips')->where('id', $tripId)->where('status', 'active')->update([
            'status' => 'completed', 'ended_at' => now(), 'updated_at' => now(),
        ]);
        abort_unless($updated === 1, 409, 'The trip was already completed or its status changed. Refresh your trip list.');
        app(TransportTripNoticeService::class)->notify($tripId, 'trip_completed', 'Transport trip completed', 'The assigned school transport trip has been completed.');
        return redirect()->route('tagore.driver.index')->with('success', 'Trip completed and closed.');
    }

    public function location(Request $request, int $tripId)
    {
        $trip = $this->assignedTrip($request, $tripId);
        abort_unless($trip->status === 'active', 422, 'Location can only be recorded for an active trip.');
        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy_m' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'speed_kmh' => ['nullable', 'numeric', 'min:0', 'max:180'],
        ]);
        DB::table('tagore_transport_gps_events')->insert($data + [
            'trip_id' => $tripId, 'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        return response()->json(['ok' => true, 'recorded_at' => now()->toIso8601String()]);
    }

    public function boarding(Request $request, int $tripId)
    {
        $trip = $this->assignedTrip($request, $tripId);
        abort_unless($trip->status === 'active', 422, 'Boarding events can only be recorded for an active trip.');
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'event_type' => ['required', 'in:boarded,deboarded'],
        ]);
        DB::transaction(function () use ($trip, $tripId, $data, $request): void {
            $student = DB::table('users as u')
                ->join('tagore_institutions as i', 'i.school_id', '=', 'u.school_id')
                ->where('u.id', (int) $data['student_id'])->where('u.usergroup_id', 6)
                ->where('u.status', 'active')->whereNull('u.deleted_at')
                ->where('i.id', (int) $trip->institution_id)->where('i.status', 'active')->whereNull('i.deleted_at')
                ->first(['u.id']);
            abort_unless($student, 422, 'Student is not active in this transport institution.');

            $assignment = DB::table('tagore_transport_assignments')->where('route_id', $trip->route_id)
                ->where('institution_id', $trip->institution_id)->where('student_id', $student->id)
                ->where('status', 'active')->lockForUpdate()->first();
            abort_unless($assignment, 422, 'Student is not assigned to this trip route.');

            $lastEvent = DB::table('tagore_transport_boardings')->where('trip_id', $tripId)
                ->where('student_id', $student->id)->orderByDesc('id')->lockForUpdate()->first();
            if ($data['event_type'] === 'boarded') {
                abort_if($lastEvent?->event_type === 'boarded', 409, 'This student is already marked as onboard.');
            } else {
                abort_unless($lastEvent?->event_type === 'boarded', 422, 'A student must be marked onboard before being deboarded.');
            }

            DB::table('tagore_transport_boardings')->insert([
                'trip_id' => $tripId, 'student_id' => $student->id, 'event_type' => $data['event_type'],
                'method' => 'driver_portal', 'recorded_by' => $request->user()->id,
                'recorded_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        $studentName = DB::table('users')->where('id', (int) $data['student_id'])->value('name') ?: 'A student';
        $noticeType = $data['event_type'] === 'boarded' ? 'student_boarded' : 'student_deboarded';
        $noticeTitle = $data['event_type'] === 'boarded' ? 'Student boarded transport' : 'Student left transport';
        app(TransportTripNoticeService::class)->notify($tripId, $noticeType, $noticeTitle, $studentName.' was marked '.$data['event_type'].' on the assigned school transport trip.', (int) $data['student_id']);
        return back()->with('success', 'Student '.$data['event_type'].' event recorded.');
    }

    private function assignedTrip(Request $request, int $tripId): object
    {
        $drivers = $this->drivers($request);
        abort_unless($drivers->isNotEmpty(), 403);
        $trip = DB::table('tagore_transport_trips as t')
            ->join('tagore_transport_routes as r', 'r.id', '=', 't.route_id')
            ->join('tagore_transport_vehicles as v', 'v.id', '=', 't.vehicle_id')
            ->where('t.id', $tripId)->whereIn('t.driver_id', $drivers->pluck('id'))
            ->first(['t.*', 'r.name as route_name', 'r.stops_json', 'r.status as route_status', 'v.registration_no', 'v.vehicle_type', 'v.status as vehicle_status']);
        abort_unless($trip, 404);
        return $trip;
    }

    private function drivers(Request $request)
    {
        return DB::table('tagore_transport_drivers as d')
            ->join('tagore_institutions as i', 'i.id', '=', 'd.institution_id')
            ->where('d.user_id', $request->user()->id)->where('d.status', 'active')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->get(['d.*', 'i.display_name as institution_name']);
    }
}
