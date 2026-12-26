<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class TransportController extends Controller
{
    public function index(Request $request): View
    {
        [$roles,$ids]=$this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','BRANCH_ADMIN','TRANSPORT','TRANSPORT_INCHARGE'])->isNotEmpty(),403);
        $institutions=DB::table('tagore_institutions')->whereIn('id',$ids)->where('status','active')->orderBy('display_name')->get(['id','display_name']);
        $routes=DB::table('tagore_transport_routes')->whereIn('institution_id',$ids)->orderBy('name')->get();
        $vehicles=DB::table('tagore_transport_vehicles')->whereIn('institution_id',$ids)->orderBy('registration_no')->get();
        $drivers=DB::table('tagore_transport_drivers as d')->leftJoin('users as u','u.id','=','d.user_id')->whereIn('d.institution_id',$ids)->orderBy('u.name')->get(['d.*','u.name as driver_name']);
        $trips=DB::table('tagore_transport_trips as t')->join('tagore_transport_routes as r','r.id','=','t.route_id')->join('tagore_transport_vehicles as v','v.id','=','t.vehicle_id')->whereIn('t.institution_id',$ids)->orderByDesc('t.id')->limit(100)->get(['t.*','r.name as route_name','v.registration_no']);
        $vehicleChecks = DB::table('tagore_transport_vehicle_checks as c')
            ->join('tagore_transport_vehicles as v', 'v.id', '=', 'c.vehicle_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'c.institution_id')
            ->whereIn('c.institution_id', $ids)->orderByRaw('CASE WHEN c.status IN (\'expired\', \'open\') THEN 0 WHEN c.status = \'due\' THEN 1 ELSE 2 END')
            ->orderByRaw('COALESCE(c.valid_until, c.due_at, c.reported_at) ASC')->limit(100)
            ->get(['c.*', 'v.registration_no', 'i.display_name as institution_name']);
        return view('tagore.transport.index',compact('institutions','routes','vehicles','drivers','trips','vehicleChecks'));
    }

    public function route(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->authorizeModule($roles);
        $d=$request->validate(['institution_id'=>'required|integer','name'=>'required|string|max:190','route_code'=>'nullable|string|max:80','academic_year_id'=>'nullable|integer','stops_json'=>'nullable|json','estimated_minutes'=>'nullable|integer|min:0','fee'=>'nullable|numeric|min:0']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        $routeCode=$d['route_code'] ?? 'R-'.Str::upper(Str::random(8));
        DB::table('tagore_transport_routes')->insert([
            'institution_id'=>(int)$d['institution_id'],
            'academic_year_id'=>$d['academic_year_id'] ?? null,
            'route_code'=>$routeCode,
            'route_name'=>$d['name'],
            'annual_amount'=>(float)($d['fee'] ?? 0),
            'name'=>$d['name'],
            'stops_json'=>$d['stops_json'] ?? null,
            'estimated_minutes'=>(int)($d['estimated_minutes'] ?? 0),
            'fee'=>(float)($d['fee'] ?? 0),
            'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        return back()->with('success','Transport route created.');
    }

    public function vehicle(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->authorizeModule($roles);
        $d=$request->validate(['institution_id'=>'required|integer','registration_no'=>'required|string|max:50','vehicle_type'=>'nullable|string|max:50','capacity'=>'required|integer|min:1','gps_device_id'=>'nullable|string|max:100']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        DB::table('tagore_transport_vehicles')->insert($d+['status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Vehicle added.');
    }

    public function driver(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->authorizeModule($roles);
        $d=$request->validate(['institution_id'=>'required|integer','user_id'=>'required|integer','license_no'=>'nullable|string|max:80','license_expiry'=>'nullable|date']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        $institution = DB::table('tagore_institutions')
            ->where('id', (int) $d['institution_id'])
            ->whereIn('id', $ids)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->first(['school_id']);
        abort_unless($institution, 403);
        abort_unless(DB::table('users')
            ->where('id', (int) $d['user_id'])
            ->where('school_id', (int) $institution->school_id)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->exists(), 422, 'Driver must be an active user of the selected institution.');
        DB::table('tagore_transport_drivers')->insert($d+['status'=>'active','created_at'=>now(),'updated_at'=>now()]);
        return back()->with('success','Driver registered.');
    }

    public function startTrip(Request $request)
    {
        [$roles,$ids]=$this->context($request); $this->authorizeModule($roles);
        $d=$request->validate(['institution_id'=>'required|integer','route_id'=>'required|integer','vehicle_id'=>'required|integer','driver_id'=>'nullable|integer']);
        abort_unless(in_array((int)$d['institution_id'],$ids,true),403);
        abort_unless(DB::table('tagore_transport_routes')->where('id',$d['route_id'])->where('institution_id',$d['institution_id'])->exists(),422);
        abort_unless(DB::table('tagore_transport_vehicles')->where('id',$d['vehicle_id'])->where('institution_id',$d['institution_id'])->exists(),422);
        if (!empty($d['driver_id'])) abort_unless(DB::table('tagore_transport_drivers')->where('id',$d['driver_id'])->where('institution_id',$d['institution_id'])->exists(),422);
        $id=DB::table('tagore_transport_trips')->insertGetId($d+['status'=>'active','started_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        app(\App\Services\Tagore\TransportTripNoticeService::class)->notify($id, 'trip_started', 'Transport trip started', 'The assigned school transport trip has started.');
        return back()->with('success','Trip started (#'.$id.').');
    }

    public function storeVehicleCheck(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeModule($roles);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'], 'vehicle_id' => ['required', 'integer'],
            'check_type' => ['required', 'in:insurance,fitness,permit,pollution,breakdown,scheduled_service'],
            'reference_no' => ['nullable', 'string', 'max:120'], 'valid_until' => ['nullable', 'date'],
            'due_at' => ['nullable', 'date'], 'notes' => ['required', 'string', 'max:2000'],
        ]);
        $institutionId = (int) $data['institution_id'];
        abort_unless(in_array($institutionId, $ids, true), 403);
        abort_unless(DB::table('tagore_transport_vehicles')->where('id', (int) $data['vehicle_id'])
            ->where('institution_id', $institutionId)->exists(), 422, 'Select a vehicle belonging to the selected institution.');
        $compliance = in_array($data['check_type'], ['insurance', 'fitness', 'permit', 'pollution'], true);
        if ($compliance) {
            abort_unless(!empty($data['valid_until']) && !empty($data['reference_no']), 422, 'Compliance records require a reference number and validity date.');
        }
        $validUntil = empty($data['valid_until']) ? null : \Illuminate\Support\Carbon::parse($data['valid_until'])->toDateString();
        $status = !$compliance ? 'open' : ($validUntil < today()->toDateString() ? 'expired' : ($validUntil <= today()->addDays(30)->toDateString() ? 'due' : 'active'));
        $id = DB::table('tagore_transport_vehicle_checks')->insertGetId([
            'institution_id' => $institutionId, 'vehicle_id' => (int) $data['vehicle_id'],
            'check_type' => $data['check_type'], 'reference_no' => $data['reference_no'] ?? null,
            'valid_until' => $validUntil, 'reported_at' => $compliance ? null : now(),
            'due_at' => empty($data['due_at']) ? null : \Illuminate\Support\Carbon::parse($data['due_at'])->toDateString(),
            'status' => $status, 'notes' => trim($data['notes']), 'created_by' => $request->user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_audit_events')->insert([
            'user_id' => $request->user()->id, 'institution_id' => $institutionId,
            'action' => 'TRANSPORT_VEHICLE_CHECK_RECORDED', 'entity_type' => 'tagore_transport_vehicle_checks', 'entity_id' => $id,
            'old_values_json' => null, 'new_values_json' => json_encode(['check_type' => $data['check_type'], 'status' => $status, 'valid_until' => $validUntil]),
            'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('success', 'Vehicle compliance / maintenance record saved.');
    }

    public function updateVehicleCheck(Request $request, int $checkId)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeModule($roles);
        $check = DB::table('tagore_transport_vehicle_checks')->where('id', $checkId)->whereIn('institution_id', $ids)->first();
        abort_unless($check, 404);
        $data = $request->validate([
            'status' => ['required', 'in:in_progress,resolved'],
            'notes' => ['required', 'string', 'max:2000'],
        ]);
        abort_unless(in_array($check->check_type, ['breakdown', 'scheduled_service'], true), 422, 'Only maintenance and breakdown records can be progressed here.');
        DB::transaction(function () use ($request, $check, $data) {
            DB::table('tagore_transport_vehicle_checks')->where('id', $check->id)->update([
                'status' => $data['status'], 'notes' => trim($data['notes']),
                'resolved_by' => $data['status'] === 'resolved' ? $request->user()->id : null,
                'resolved_at' => $data['status'] === 'resolved' ? now() : null, 'updated_at' => now(),
            ]);
            DB::table('tagore_audit_events')->insert([
                'user_id' => $request->user()->id, 'institution_id' => $check->institution_id,
                'action' => 'TRANSPORT_MAINTENANCE_STATUS_CHANGED', 'entity_type' => 'tagore_transport_vehicle_checks', 'entity_id' => $check->id,
                'old_values_json' => json_encode(['status' => $check->status]), 'new_values_json' => json_encode(['status' => $data['status']]),
                'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        });
        return back()->with('success', 'Vehicle maintenance status updated.');
    }

    public function parentTracking(Request $request): View
    {
        [$roles] = $this->context($request);
        abort_unless($roles->contains('PARENT'), 403);
        $studentIds = DB::table('tagore_parent_students')->where('parent_user_id', $request->user()->id)
            ->where('status', 'active')->pluck('student_id')->map(fn ($id) => (int) $id)->all();
        $assignments = collect();
        if ($studentIds) {
            $assignments = DB::table('tagore_transport_assignments as a')
                ->join('users as s', 's.id', '=', 'a.student_id')
                ->join('tagore_transport_routes as r', 'r.id', '=', 'a.route_id')
                ->join('tagore_institutions as i', 'i.id', '=', 'a.institution_id')
                ->whereIn('a.student_id', $studentIds)->where('a.status', 'active')
                ->where('i.status', 'active')->whereNull('i.deleted_at')->whereColumn('i.school_id', 's.school_id')->whereColumn('r.institution_id', 'a.institution_id')
                ->orderBy('s.name')->get(['a.student_id', 'a.route_id', 'a.institution_id', 's.name as student_name', 'r.name as route_name', 'r.route_code', 'r.stops_json', 'r.estimated_minutes', 'i.display_name as institution_name']);
            foreach ($assignments as $assignment) {
                $trip = DB::table('tagore_transport_trips as t')
                    ->join('tagore_transport_vehicles as v', 'v.id', '=', 't.vehicle_id')
                    ->leftJoin('tagore_transport_drivers as d', 'd.id', '=', 't.driver_id')
                    ->leftJoin('users as driver', 'driver.id', '=', 'd.user_id')
                    ->where('t.institution_id', $assignment->institution_id)->where('t.route_id', $assignment->route_id)
                    ->orderByRaw("CASE WHEN t.status = 'active' THEN 0 ELSE 1 END")->orderByDesc('t.id')
                    ->first(['t.id', 't.status', 't.started_at', 't.ended_at', 'v.registration_no', 'v.vehicle_type', 'driver.name as driver_name']);
                $assignment->trip = $trip;
                $assignment->gps = $trip ? DB::table('tagore_transport_gps_events')->where('trip_id', $trip->id)->orderByDesc('recorded_at')->first() : null;
                $assignment->boarding = $trip ? DB::table('tagore_transport_boardings')->where('trip_id', $trip->id)->where('student_id', $assignment->student_id)->orderByDesc('recorded_at')->first() : null;
            }
        }
        return view('tagore.transport.parent-tracking', compact('assignments'));
    }

    public function gpsPing(Request $request,int $tripId)
    {
        [$roles,$ids]=$this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['TRANSPORT','TRANSPORT_INCHARGE','PRINCIPAL','BRANCH_ADMIN'])->isNotEmpty(),403);
        $trip=DB::table('tagore_transport_trips')->where('id',$tripId)->whereIn('institution_id',$ids)->first(); abort_unless($trip,404);
        $d=$request->validate(['latitude'=>'required|numeric|between:-90,90','longitude'=>'required|numeric|between:-180,180','speed_kmh'=>'nullable|numeric|min:0','accuracy_m'=>'nullable|numeric|min:0','recorded_at'=>'nullable|date']);
        DB::table('tagore_transport_gps_events')->insert($d+['trip_id'=>$tripId,'recorded_at'=>$d['recorded_at']??now(),'created_at'=>now(),'updated_at'=>now()]);
        return response()->json(['ok'=>true,'trip_id'=>$tripId,'recorded_at'=>$d['recorded_at']??now()]);
    }

    public function live(Request $request,int $tripId)
    {
        [$roles,$ids]=$this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['TRANSPORT','TRANSPORT_INCHARGE','PRINCIPAL','BRANCH_ADMIN'])->isNotEmpty() || $roles->contains('PARENT'),403);
        $trip=DB::table('tagore_transport_trips')->where('id',$tripId)->first();
        abort_unless($trip,404);
        if ($roles->contains('PARENT') && !$roles->contains('OWNER') && !$roles->intersect(['TRANSPORT','TRANSPORT_INCHARGE','PRINCIPAL','BRANCH_ADMIN'])->isNotEmpty()) {
            $studentIds=DB::table('tagore_parent_students')->where('parent_user_id',$request->user()->id)->where('status','active')->pluck('student_id');
            abort_unless(DB::table('tagore_transport_assignments')->where('route_id',$trip->route_id)->whereIn('student_id',$studentIds)->where('status','active')->exists(),403);
        } else {
            abort_unless(in_array((int)$trip->institution_id,$ids,true),403);
        }
        $gps=DB::table('tagore_transport_gps_events')->where('trip_id',$tripId)->orderByDesc('recorded_at')->first();
        return response()->json(['trip'=>$trip,'gps'=>$gps]);
    }

    public function boarding(Request $request,int $tripId)
    {
        [$roles,$ids]=$this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['TRANSPORT','TRANSPORT_INCHARGE','PRINCIPAL','BRANCH_ADMIN'])->isNotEmpty(),403);
        $trip=DB::table('tagore_transport_trips')->where('id',$tripId)->whereIn('institution_id',$ids)->first(); abort_unless($trip,404);
        $d=$request->validate(['student_id'=>'required|integer','event_type'=>'required|in:boarded,deboarded','method'=>'nullable|string|max:30']);
        $student = DB::table('users as u')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'u.school_id')
            ->where('u.id', (int) $d['student_id'])
            ->where('u.usergroup_id', 6)->where('u.status', 'active')->whereNull('u.deleted_at')
            ->where('i.id', (int) $trip->institution_id)->where('i.status', 'active')->whereNull('i.deleted_at')
            ->first(['u.id']);
        abort_unless($student, 422, 'Student is not active in this transport institution.');
        abort_unless(DB::table('tagore_transport_assignments')
            ->where('route_id', $trip->route_id)->where('student_id', $student->id)->where('status', 'active')->exists(),
            422, 'Student is not actively assigned to this trip route.');
        DB::table('tagore_transport_boardings')->insert($d+['trip_id'=>$tripId,'recorded_by'=>$request->user()->id,'recorded_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);
        return response()->json(['ok'=>true]);
    }

    private function authorizeModule($roles): void { abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL','BRANCH_ADMIN','TRANSPORT','TRANSPORT_INCHARGE'])->isNotEmpty(),403); }

    private function context(Request $request): array
    {
        $userId=(int)$request->user()->id;
        $assignments = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)
            ->where('ur.status', 'active')
            ->where('r.status', 'active')
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()));
        $roles = (clone $assignments)->pluck('r.code')->unique()->values();
        $ids = $roles->contains('OWNER')
            ? DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : (clone $assignments)->whereNotNull('ur.institution_id')
                ->whereIn('ur.institution_id', DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->select('id'))
                ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        return [$roles,$ids];
    }
}
