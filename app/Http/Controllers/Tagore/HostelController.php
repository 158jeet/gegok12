<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class HostelController extends Controller
{
    private const HOSTEL_ROLES = ['HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN', 'MESS_INCHARGE'];

    public function index(Request $request): View
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', ...self::HOSTEL_ROLES]);

        $institutions = DB::table('tagore_institutions')
            ->whereIn('id', $ids)->where('status', 'active')
            ->orderBy('display_name')->get(['id', 'display_name']);
        $institutionId = $this->selectedInstitution($request, $ids, $institutions);

        $schoolId = DB::table('tagore_institutions')->where('id', $institutionId)->value('school_id');
        $students = DB::table('users')->where('school_id', $schoolId)->where('usergroup_id', 6)
            ->whereNull('deleted_at')->orderBy('name')->limit(1000)->get(['id', 'name']);

        $rooms = DB::table('tagore_hostel_rooms as r')
            ->leftJoin('tagore_hostel_allocations as a', function ($join) {
                $join->on('a.room_id', '=', 'r.id')->where('a.status', '=', 'active');
            })
            ->where('r.institution_id', $institutionId)->where('r.status', 'active')
            ->groupBy('r.id', 'r.institution_id', 'r.hostel_name', 'r.room_no', 'r.beds', 'r.fee', 'r.status', 'r.created_at', 'r.updated_at')
            ->orderBy('r.hostel_name')->orderBy('r.room_no')
            ->get(['r.*', DB::raw('COUNT(a.id) as occupied_beds')]);

        $allocations = DB::table('tagore_hostel_allocations as a')
            ->join('tagore_hostel_rooms as r', 'r.id', '=', 'a.room_id')
            ->join('users as u', 'u.id', '=', 'a.student_id')
            ->where('r.institution_id', $institutionId)->where('a.status', 'active')
            ->orderBy('r.hostel_name')->orderBy('r.room_no')->orderBy('a.bed_no')
            ->get(['a.*', 'r.hostel_name', 'r.room_no', 'u.name as student_name']);

        $outpasses = DB::table('tagore_hostel_outpasses as o')
            ->join('users as u', 'u.id', '=', 'o.student_id')
            ->where('o.institution_id', $institutionId)
            ->orderByRaw("CASE WHEN o.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('o.departure_at')->limit(60)
            ->get(['o.*', 'u.name as student_name']);

        $rollCalls = DB::table('tagore_hostel_roll_calls as rc')
            ->join('users as u', 'u.id', '=', 'rc.student_id')
            ->where('rc.institution_id', $institutionId)
            ->whereDate('rc.attendance_date', today())
            ->orderBy('rc.session')->orderBy('u.name')
            ->get(['rc.*', 'u.name as student_name']);

        $menus = DB::table('tagore_hostel_mess_menus')
            ->where('institution_id', $institutionId)
            ->whereDate('menu_date', '>=', today()->subDays(1))
            ->orderBy('menu_date')->orderBy('meal_slot')->limit(20)->get();

        $laundry = DB::table('tagore_hostel_laundry_tickets as l')
            ->join('users as u', 'u.id', '=', 'l.student_id')
            ->where('l.institution_id', $institutionId)
            ->orderByRaw("CASE WHEN l.status IN ('collected','washing','ready') THEN 0 ELSE 1 END")
            ->orderByDesc('l.created_at')->limit(50)
            ->get(['l.*', 'u.name as student_name']);

        $incidents = DB::table('tagore_hostel_incidents as i')
            ->leftJoin('users as u', 'u.id', '=', 'i.student_id')
            ->where('i.institution_id', $institutionId)
            ->orderByRaw("CASE WHEN i.status IN ('open','investigating') THEN 0 ELSE 1 END")
            ->orderByDesc('i.incident_at')->limit(50)
            ->get(['i.*', 'u.name as student_name']);

        $maintenance = DB::table('tagore_hostel_maintenance as m')
            ->leftJoin('tagore_hostel_rooms as r', 'r.id', '=', 'm.room_id')
            ->where('m.institution_id', $institutionId)
            ->orderByRaw("CASE WHEN m.status IN ('open','in_progress','blocked') THEN 0 ELSE 1 END")
            ->orderByDesc('m.created_at')->limit(50)
            ->get(['m.*', 'r.hostel_name', 'r.room_no']);

        $canManageWellbeing = $roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN'])->isNotEmpty();
        $welfareCheckins = collect();
        $openWelfareFollowups = 0;
        if ($canManageWellbeing) {
            $welfareCheckins = DB::table('tagore_hostel_welfare_checkins as w')
                ->join('users as student', 'student.id', '=', 'w.student_id')
                ->join('users as recorder', 'recorder.id', '=', 'w.recorded_by')
                ->leftJoin('users as reviewer', 'reviewer.id', '=', 'w.reviewed_by')
                ->where('w.institution_id', $institutionId)
                ->orderByDesc('w.checkin_date')->orderByDesc('w.id')->limit(60)
                ->get(['w.*', 'student.name as student_name', 'recorder.name as recorder_name', 'reviewer.name as reviewer_name']);
            $openWelfareFollowups = DB::table('tagore_hostel_welfare_checkins')
                ->where('institution_id', $institutionId)->where('follow_up_required', true)
                ->whereIn('follow_up_status', ['open', 'in_progress'])->count();
        }

        $events = DB::table('tagore_hostel_events as e')
            ->join('users as actor', 'actor.id', '=', 'e.actor_user_id')
            ->where('e.institution_id', $institutionId)
            ->orderByDesc('e.occurred_at')->limit(50)
            ->get(['e.event_type', 'e.subject_type', 'e.subject_id', 'e.payload_json', 'e.occurred_at', 'actor.name as actor_name']);

        $stats = [
            'rooms' => $rooms->count(),
            'beds' => (int) $rooms->sum('beds'),
            'occupied' => (int) $rooms->sum('occupied_beds'),
            'pending_outpasses' => DB::table('tagore_hostel_outpasses')->where('institution_id', $institutionId)->where('status', 'pending')->count(),
            'open_incidents' => DB::table('tagore_hostel_incidents')->where('institution_id', $institutionId)->whereIn('status', ['open', 'investigating'])->count(),
            'open_maintenance' => DB::table('tagore_hostel_maintenance')->where('institution_id', $institutionId)->whereIn('status', ['open', 'in_progress', 'blocked'])->count(),
            'open_welfare_followups' => $openWelfareFollowups,
        ];

        return view('tagore.hostel.index', compact(
            'roles', 'institutions', 'institutionId', 'students', 'rooms', 'allocations',
            'outpasses', 'rollCalls', 'menus', 'laundry', 'incidents', 'maintenance', 'welfareCheckins', 'events', 'stats'
        ));
    }

    public function storeRoom(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'hostel_name' => 'required|string|max:100',
            'room_no' => 'required|string|max:30',
            'beds' => 'required|integer|min:1|max:100',
            'fee' => 'nullable|numeric|min:0|max:10000000',
        ]);
        abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);
        $data['fee'] = $data['fee'] ?? 0;

        $roomId = DB::table('tagore_hostel_rooms')->insertGetId($data + [
            'fee' => $data['fee'] ?? 0,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->recordEvent((int) $data['institution_id'], $request, 'ROOM_CREATED', 'room', $roomId, [
            'hostel_name' => $data['hostel_name'], 'room_no' => $data['room_no'], 'beds' => (int) $data['beds'],
        ]);

        return back()->with('success', 'Hostel room created.');
    }

    public function allocate(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate([
            'room_id' => 'required|integer',
            'student_id' => 'required|integer',
            'bed_no' => 'required|string|max:30',
            'check_in' => 'required|date',
        ]);

        DB::transaction(function () use ($data, $ids, $request) {
            $room = DB::table('tagore_hostel_rooms')->where('id', $data['room_id'])->lockForUpdate()->first();
            abort_unless($room && in_array((int) $room->institution_id, $ids, true) && $room->status === 'active', 403);

            $institution = DB::table('tagore_institutions')->where('id', $room->institution_id)->first();
            $data['bed_no'] = trim($data['bed_no']);
            $student = DB::table('users')->where('id', $data['student_id'])->lockForUpdate()
                ->where('school_id', $institution->school_id)
                ->where('usergroup_id', 6)->whereNull('deleted_at')->first();
            abort_unless($student, 422, 'Student does not belong to this institution.');

            $alreadyAllocated = DB::table('tagore_hostel_allocations as a')
                ->join('tagore_hostel_rooms as r', 'r.id', '=', 'a.room_id')
                ->where('r.institution_id', $room->institution_id)
                ->where('a.student_id', $student->id)->where('a.status', 'active')->exists();
            abort_if($alreadyAllocated, 422, 'Student already has an active hostel allocation.');

            $occupied = DB::table('tagore_hostel_allocations')
                ->where('room_id', $room->id)->where('status', 'active');
            abort_if((clone $occupied)->count() >= (int) $room->beds, 422, 'This room has reached its bed capacity.');
            abort_if((clone $occupied)->where('bed_no', trim($data['bed_no']))->exists(), 422, 'That bed is already occupied.');

            $allocationId = DB::table('tagore_hostel_allocations')->insertGetId($data + [
                'bed_no' => trim($data['bed_no']),
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->recordEvent((int) $room->institution_id, $request, 'RESIDENT_ALLOCATED', 'allocation', $allocationId, [
                'student_id' => (int) $student->id, 'room_id' => (int) $room->id, 'bed_no' => $data['bed_no'],
            ]);
        });

        return back()->with('success', 'Student allocated to hostel bed.');
    }

    public function checkout(Request $request, int $allocationId)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $allocation = DB::table('tagore_hostel_allocations as a')
            ->join('tagore_hostel_rooms as r', 'r.id', '=', 'a.room_id')
            ->where('a.id', $allocationId)->whereIn('r.institution_id', $ids)
            ->where('a.status', 'active')->first(['a.id', 'r.institution_id']);
        abort_unless($allocation, 404);

        DB::table('tagore_hostel_allocations')->where('id', $allocationId)->update([
            'status' => 'checked_out',
            'check_out' => $request->validate(['check_out' => 'nullable|date'])['check_out'] ?? today()->toDateString(),
            'updated_at' => now(),
        ]);
        $this->recordEvent((int) $allocation->institution_id, $request, 'RESIDENT_CHECKED_OUT', 'allocation', $allocationId);

        return back()->with('success', 'Resident checked out and bed released.');
    }

    public function rollCall(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'student_id' => 'required|integer',
            'attendance_date' => 'required|date',
            'session' => 'required|in:morning,evening,night',
            'status' => 'required|in:present,absent,late,on_leave',
            'remarks' => 'nullable|string|max:500',
        ]);
        abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);
        $this->assertResident((int) $data['institution_id'], (int) $data['student_id']);

        DB::table('tagore_hostel_roll_calls')->updateOrInsert(
            [
                'institution_id' => $data['institution_id'],
                'student_id' => $data['student_id'],
                'attendance_date' => $data['attendance_date'],
                'session' => $data['session'],
            ],
            [
                'status' => $data['status'],
                'marked_by' => $request->user()->id,
                'remarks' => $data['remarks'] ?? null,
                'updated_at' => now(),
                'created_at' => now(),
            ]
        );
        $rollCallId = DB::table('tagore_hostel_roll_calls')->where('institution_id', $data['institution_id'])
            ->where('student_id', $data['student_id'])->where('attendance_date', $data['attendance_date'])
            ->where('session', $data['session'])->value('id');
        $this->recordEvent((int) $data['institution_id'], $request, 'ROLL_CALL_SAVED', 'roll_call', (int) $rollCallId, [
            'student_id' => (int) $data['student_id'], 'session' => $data['session'], 'status' => $data['status'],
        ]);

        return back()->with('success', 'Hostel roll call saved.');
    }

    public function storeOutpass(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'student_id' => 'required|integer',
            'purpose' => 'required|string|max:120',
            'reason' => 'required|string|max:2000',
            'departure_at' => 'required|date',
            'expected_return_at' => 'required|date|after:departure_at',
        ]);
        abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);
        $allocation = $this->assertResident((int) $data['institution_id'], (int) $data['student_id']);

        $outpassId = DB::table('tagore_hostel_outpasses')->insertGetId($data + [
            'allocation_id' => $allocation->id,
            'status' => 'pending',
            'requested_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->recordEvent((int) $data['institution_id'], $request, 'OUTPASS_REQUESTED', 'outpass', $outpassId, [
            'student_id' => (int) $data['student_id'], 'status' => 'pending',
        ]);

        return back()->with('success', 'Outpass request submitted for approval.');
    }

    public function decideOutpass(Request $request, int $outpassId)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate([
            'decision' => 'required|in:approved,rejected',
            'decision_notes' => 'nullable|string|max:1000',
        ]);
        $outpass = DB::table('tagore_hostel_outpasses')
            ->where('id', $outpassId)->whereIn('institution_id', $ids)
            ->where('status', 'pending')->first();
        abort_unless($outpass, 404);
        abort_if((int) $outpass->requested_by === (int) $request->user()->id, 422, 'The requester cannot approve their own outpass.');

        DB::table('tagore_hostel_outpasses')->where('id', $outpassId)->update([
            'status' => $data['decision'],
            'decided_by' => $request->user()->id,
            'decision_notes' => $data['decision_notes'] ?? null,
            'decided_at' => now(),
            'updated_at' => now(),
        ]);
        $this->recordEvent((int) $outpass->institution_id, $request, 'OUTPASS_DECIDED', 'outpass', $outpassId, ['status' => $data['decision']]);

        return back()->with('success', 'Outpass ' . $data['decision'] . '.');
    }

    public function saveMessMenu(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'MESS_INCHARGE']);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'menu_date' => 'required|date',
            'meal_slot' => 'required|in:breakfast,lunch,evening_snacks,dinner',
            'menu' => 'required|string|max:5000',
        ]);
        abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);

        DB::table('tagore_hostel_mess_menus')->updateOrInsert(
            ['institution_id' => $data['institution_id'], 'menu_date' => $data['menu_date'], 'meal_slot' => $data['meal_slot']],
            ['menu' => trim($data['menu']), 'status' => 'published', 'created_by' => $request->user()->id, 'updated_at' => now(), 'created_at' => now()]
        );
        $menuId = DB::table('tagore_hostel_mess_menus')->where('institution_id', $data['institution_id'])
            ->where('menu_date', $data['menu_date'])->where('meal_slot', $data['meal_slot'])->value('id');
        $this->recordEvent((int) $data['institution_id'], $request, 'MESS_MENU_PUBLISHED', 'mess_menu', (int) $menuId, ['meal_slot' => $data['meal_slot']]);

        return back()->with('success', 'Mess menu published.');
    }

    public function recordMeal(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'MESS_INCHARGE', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'student_id' => 'required|integer',
            'meal_date' => 'required|date',
            'meal_slot' => 'required|in:breakfast,lunch,evening_snacks,dinner',
            'status' => 'required|in:taken,skipped',
        ]);
        abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);
        $this->assertResident((int) $data['institution_id'], (int) $data['student_id']);

        DB::table('tagore_hostel_meal_attendance')->updateOrInsert(
            ['institution_id' => $data['institution_id'], 'student_id' => $data['student_id'], 'meal_date' => $data['meal_date'], 'meal_slot' => $data['meal_slot']],
            ['status' => $data['status'], 'recorded_by' => $request->user()->id, 'updated_at' => now(), 'created_at' => now()]
        );
        $mealId = DB::table('tagore_hostel_meal_attendance')->where('institution_id', $data['institution_id'])
            ->where('student_id', $data['student_id'])->where('meal_date', $data['meal_date'])
            ->where('meal_slot', $data['meal_slot'])->value('id');
        $this->recordEvent((int) $data['institution_id'], $request, 'MEAL_ATTENDANCE_RECORDED', 'meal_attendance', (int) $mealId, [
            'student_id' => (int) $data['student_id'], 'meal_slot' => $data['meal_slot'], 'status' => $data['status'],
        ]);

        return back()->with('success', 'Meal attendance recorded.');
    }

    public function storeLaundry(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'student_id' => 'required|integer',
            'items_summary' => 'required|string|max:500',
            'item_count' => 'required|integer|min:1|max:500',
        ]);
        abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);
        $this->assertResident((int) $data['institution_id'], (int) $data['student_id']);

        $ticketId = DB::table('tagore_hostel_laundry_tickets')->insertGetId($data + [
            'ticket_no' => 'LND-' . $data['institution_id'] . '-' . now()->format('ymd') . '-' . Str::upper(Str::random(6)),
            'status' => 'collected',
            'collected_at' => now(),
            'recorded_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->recordEvent((int) $data['institution_id'], $request, 'LAUNDRY_TICKET_CREATED', 'laundry_ticket', $ticketId, [
            'student_id' => (int) $data['student_id'], 'item_count' => (int) $data['item_count'],
        ]);

        return back()->with('success', 'Laundry ticket created.');
    }

    public function updateLaundry(Request $request, int $ticketId)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate(['status' => 'required|in:collected,washing,ready,returned,lost']);
        $ticket = DB::table('tagore_hostel_laundry_tickets')->where('id', $ticketId)->whereIn('institution_id', $ids)->first();
        abort_unless($ticket, 404);

        DB::table('tagore_hostel_laundry_tickets')->where('id', $ticketId)->update([
            'status' => $data['status'],
            'returned_at' => $data['status'] === 'returned' ? now() : $ticket->returned_at,
            'updated_at' => now(),
        ]);
        $this->recordEvent((int) $ticket->institution_id, $request, 'LAUNDRY_STATUS_CHANGED', 'laundry_ticket', $ticketId, ['status' => $data['status']]);

        return back()->with('success', 'Laundry status updated.');
    }

    public function storeIncident(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'student_id' => 'nullable|integer',
            'incident_at' => 'required|date',
            'category' => 'required|string|max:80',
            'severity' => 'required|in:low,medium,high,critical',
            'description' => 'required|string|max:5000',
        ]);
        abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);
        if (!empty($data['student_id'])) {
            $this->assertResident((int) $data['institution_id'], (int) $data['student_id']);
        }

        $incidentId = DB::table('tagore_hostel_incidents')->insertGetId($data + [
            'status' => 'open',
            'reported_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->recordEvent((int) $data['institution_id'], $request, 'INCIDENT_REPORTED', 'incident', $incidentId, [
            'student_id' => $data['student_id'] ?? null, 'severity' => $data['severity'],
        ]);

        return back()->with('success', 'Hostel incident recorded.');
    }

    public function updateIncident(Request $request, int $incidentId)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate([
            'status' => 'required|in:open,investigating,resolved,closed',
            'action_taken' => 'nullable|string|max:5000',
        ]);
        $incident = DB::table('tagore_hostel_incidents')->where('id', $incidentId)->whereIn('institution_id', $ids)->first();
        abort_unless($incident, 404);

        DB::table('tagore_hostel_incidents')->where('id', $incidentId)->update([
            'status' => $data['status'],
            'action_taken' => $data['action_taken'] ?? null,
            'verified_by' => in_array($data['status'], ['resolved', 'closed'], true) ? $request->user()->id : null,
            'verified_at' => in_array($data['status'], ['resolved', 'closed'], true) ? now() : null,
            'updated_at' => now(),
        ]);
        $this->recordEvent((int) $incident->institution_id, $request, 'INCIDENT_STATUS_CHANGED', 'incident', $incidentId, ['status' => $data['status']]);

        return back()->with('success', 'Incident status updated.');
    }

    public function storeWelfareCheckin(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'student_id' => 'required|integer',
            'checkin_date' => 'required|date|before_or_equal:today',
            'mood' => 'required|in:positive,stable,low,distressed',
            'score' => 'required|integer|between:1,5',
            'notes' => 'nullable|string|max:2000',
            'follow_up_required' => 'nullable|boolean',
        ]);
        abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);
        $this->assertResident((int) $data['institution_id'], (int) $data['student_id']);

        $followUpRequired = (bool) ($data['follow_up_required'] ?? false)
            || in_array($data['mood'], ['low', 'distressed'], true)
            || (int) $data['score'] <= 2;
        $checkinId = DB::table('tagore_hostel_welfare_checkins')->insertGetId([
            'institution_id' => (int) $data['institution_id'],
            'student_id' => (int) $data['student_id'],
            'recorded_by' => (int) $request->user()->id,
            'checkin_date' => $data['checkin_date'],
            'mood' => $data['mood'],
            'score' => (int) $data['score'],
            'notes' => $data['notes'] ?? null,
            'follow_up_required' => $followUpRequired,
            'follow_up_status' => $followUpRequired ? 'open' : 'not_required',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->recordEvent((int) $data['institution_id'], $request, 'RESIDENT_WELLBEING_RECORDED', 'welfare_checkin', $checkinId, [
            'student_id' => (int) $data['student_id'],
            'mood' => $data['mood'],
            'score' => (int) $data['score'],
            'follow_up_required' => $followUpRequired,
        ]);

        return back()->with('success', 'Resident wellbeing check-in recorded.');
    }

    public function updateWelfareFollowup(Request $request, int $checkinId)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate([
            'follow_up_status' => 'required|in:open,in_progress,resolved',
            'follow_up_note' => 'nullable|string|max:2000',
        ]);
        $checkin = DB::table('tagore_hostel_welfare_checkins')
            ->where('id', $checkinId)->whereIn('institution_id', $ids)
            ->where('follow_up_required', true)->first();
        abort_unless($checkin, 404);

        DB::table('tagore_hostel_welfare_checkins')->where('id', $checkinId)->update([
            'follow_up_status' => $data['follow_up_status'],
            'follow_up_note' => $data['follow_up_note'] ?? null,
            'reviewed_by' => (int) $request->user()->id,
            'reviewed_at' => now(),
            'updated_at' => now(),
        ]);
        $this->recordEvent((int) $checkin->institution_id, $request, 'RESIDENT_WELLBEING_FOLLOWUP_UPDATED', 'welfare_checkin', $checkinId, [
            'student_id' => (int) $checkin->student_id,
            'follow_up_status' => $data['follow_up_status'],
        ]);

        return back()->with('success', 'Resident wellbeing follow-up updated.');
    }

    public function storeMaintenance(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'room_id' => 'nullable|integer',
            'category' => 'required|string|max:80',
            'priority' => 'required|in:low,normal,high,urgent',
            'description' => 'required|string|max:5000',
            'due_date' => 'nullable|date',
        ]);
        abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);
        if (!empty($data['room_id'])) {
            abort_unless(DB::table('tagore_hostel_rooms')->where('id', $data['room_id'])->where('institution_id', $data['institution_id'])->exists(), 422, 'Room is outside this institution.');
        }

        $requestId = DB::table('tagore_hostel_maintenance')->insertGetId($data + [
            'status' => 'open',
            'reported_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->recordEvent((int) $data['institution_id'], $request, 'MAINTENANCE_REPORTED', 'maintenance', $requestId, [
            'room_id' => $data['room_id'] ?? null, 'priority' => $data['priority'],
        ]);

        return back()->with('success', 'Maintenance request recorded.');
    }

    public function updateMaintenance(Request $request, int $requestId)
    {
        [$roles, $ids] = $this->context($request);
        $this->authorizeRoles($roles, ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN']);
        $data = $request->validate(['status' => 'required|in:open,in_progress,blocked,completed,cancelled']);
        $item = DB::table('tagore_hostel_maintenance')->where('id', $requestId)->whereIn('institution_id', $ids)->first();
        abort_unless($item, 404);

        DB::table('tagore_hostel_maintenance')->where('id', $requestId)->update([
            'status' => $data['status'],
            'completed_by' => $data['status'] === 'completed' ? $request->user()->id : null,
            'completed_at' => $data['status'] === 'completed' ? now() : null,
            'updated_at' => now(),
        ]);
        $this->recordEvent((int) $item->institution_id, $request, 'MAINTENANCE_STATUS_CHANGED', 'maintenance', $requestId, ['status' => $data['status']]);

        return back()->with('success', 'Maintenance request updated.');
    }

    private function recordEvent(int $institutionId, Request $request, string $eventType, string $subjectType, int $subjectId, array $payload = []): void
    {
        DB::table('tagore_hostel_events')->insert([
            'institution_id' => $institutionId,
            'actor_user_id' => $request->user()->id,
            'event_type' => $eventType,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'payload_json' => json_encode($payload, JSON_THROW_ON_ERROR),
            'occurred_at' => now(),
        ]);
    }

    private function assertResident(int $institutionId, int $studentId): object
    {
        $allocation = DB::table('tagore_hostel_allocations as a')
            ->join('tagore_hostel_rooms as r', 'r.id', '=', 'a.room_id')
            ->where('r.institution_id', $institutionId)
            ->where('a.student_id', $studentId)
            ->where('a.status', 'active')
            ->first(['a.id', 'a.student_id']);
        abort_unless($allocation, 422, 'Student does not have an active allocation in this hostel.');
        return $allocation;
    }

    private function selectedInstitution(Request $request, array $ids, $institutions): int
    {
        $selected = (int) $request->query('institution_id', $institutions->first()->id ?? 0);
        abort_unless(in_array($selected, $ids, true), 403);
        return $selected;
    }

    private function authorizeRoles($roles, array $allowed): void
    {
        abort_unless($roles->contains('OWNER') || $roles->intersect($allowed)->isNotEmpty(), 403);
    }

    private function context(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $roles = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->pluck('r.code')->unique()->values();

        $ids = $roles->contains('OWNER')
            ? DB::table('tagore_institutions')->where('status', 'active')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : DB::table('tagore_user_roles')->where('user_id', $userId)->where('status', 'active')
                ->whereNotNull('institution_id')->pluck('institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        return [$roles, $ids];
    }
}
