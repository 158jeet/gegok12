<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class HostelDailyCloseController extends Controller
{
    private function scope(Request $request): array
    {
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $request->user()->id)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN'])->isNotEmpty(), 403);
        $ids = $roles->contains('OWNER')
            ? DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                ->where('ur.user_id', $request->user()->id)->where('ur.status', 'active')
                ->whereIn('r.code', ['PRINCIPAL', 'BRANCH_ADMIN', 'HOSTEL', 'HOSTEL_SUPERINTENDENT', 'WARDEN'])
                ->whereNotNull('ur.institution_id')
                ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
                ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
                ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        abort_if(!$ids, 403);
        return [$roles, $ids];
    }

    private function snapshot(int $institutionId, string $date): array
    {
        $residents = DB::table('tagore_hostel_allocations as a')
            ->join('tagore_hostel_rooms as r', 'r.id', '=', 'a.room_id')
            ->where('r.institution_id', $institutionId)->where('a.status', 'active')->count();
        $activeStudentIds = DB::table('tagore_hostel_allocations as a')
            ->join('tagore_hostel_rooms as r', 'r.id', '=', 'a.room_id')
            ->where('r.institution_id', $institutionId)
            ->where('a.status', 'active')
            ->select('a.student_id');
        $recorded = DB::table('tagore_hostel_roll_calls')
            ->where('institution_id', $institutionId)
            ->whereDate('attendance_date', $date)
            ->whereIn('student_id', $activeStudentIds)
            ->whereIn('session', ['morning', 'evening', 'night'])
            ->count();
        return [
            'active_residents' => $residents,
            'roll_call_expected' => $residents * 3,
            'roll_call_recorded' => $recorded,
            'pending_outpasses' => DB::table('tagore_hostel_outpasses')->where('institution_id', $institutionId)->where('status', 'pending')->count(),
            'open_incidents' => DB::table('tagore_hostel_incidents')->where('institution_id', $institutionId)->whereIn('status', ['open', 'investigating'])->count(),
            'open_maintenance' => DB::table('tagore_hostel_maintenance')->where('institution_id', $institutionId)->whereIn('status', ['open', 'in_progress', 'blocked'])->count(),
            'laundry_not_acknowledged' => DB::table('tagore_hostel_laundry_tickets')->where('institution_id', $institutionId)
                ->where('status', 'returned')->whereNull('resident_acknowledged_at')->count(),
        ];
    }

    public function index(Request $request): View
    {
        [, $ids] = $this->scope($request);
        $institutionId = (int) $request->query('institution_id', $ids[0]);
        abort_unless(in_array($institutionId, $ids, true), 403);
        $institutions = DB::table('tagore_institutions')->whereIn('id', $ids)->where('status', 'active')->orderBy('display_name')->get(['id', 'display_name']);
        $date = today()->toDateString();
        $snapshot = $this->snapshot($institutionId, $date);
        $closes = DB::table('tagore_hostel_daily_closes as c')->join('users as u', 'u.id', '=', 'c.closed_by')
            ->where('c.institution_id', $institutionId)->orderByDesc('c.close_date')->limit(30)
            ->get(['c.*', 'u.name as closer_name']);
        $alreadyClosed = DB::table('tagore_hostel_daily_closes')->where('institution_id', $institutionId)->whereDate('close_date', $date)->exists();
        $laundry = DB::table('tagore_hostel_laundry_tickets as l')->join('users as u', 'u.id', '=', 'l.student_id')
            ->where('l.institution_id', $institutionId)->where('l.status', 'returned')->whereNull('l.resident_acknowledged_at')
            ->orderByDesc('l.returned_at')->limit(50)->get(['l.*', 'u.name as resident_name']);
        return view('tagore.hostel-daily-close.index', compact('institutions', 'institutionId', 'date', 'snapshot', 'closes', 'alreadyClosed', 'laundry'));
    }

    public function store(Request $request)
    {
        [, $ids] = $this->scope($request);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'close_date' => 'required|date|date_equals:today',
            'attendance_reviewed' => 'required|accepted',
            'outpasses_reviewed' => 'required|accepted',
            'incidents_reviewed' => 'required|accepted',
            'laundry_reviewed' => 'required|accepted',
            'hygiene_checked' => 'required|accepted',
            'hygiene_evidence' => 'required|string|min:20|max:2000',
            'exceptions_and_actions' => 'nullable|string|max:5000',
        ]);
        $institutionId = (int) $data['institution_id'];
        abort_unless(in_array($institutionId, $ids, true), 403);
        $snapshot = $this->snapshot($institutionId, $data['close_date']);
        $hasExceptions = $snapshot['roll_call_recorded'] < $snapshot['roll_call_expected']
            || $snapshot['pending_outpasses'] > 0 || $snapshot['open_incidents'] > 0
            || $snapshot['open_maintenance'] > 0 || $snapshot['laundry_not_acknowledged'] > 0;
        if ($hasExceptions && blank($data['exceptions_and_actions'] ?? null)) {
            return back()->withErrors(['exceptions_and_actions' => 'Record the outstanding items and the action/owner before closing the day.'])->withInput();
        }
        DB::transaction(function () use ($institutionId, $data, $snapshot, $request) {
            $existing = DB::table('tagore_hostel_daily_closes')->where('institution_id', $institutionId)
                ->whereDate('close_date', $data['close_date'])->lockForUpdate()->exists();
            abort_if($existing, 409, 'This institution day has already been closed.');
            $closeId = DB::table('tagore_hostel_daily_closes')->insertGetId($snapshot + [
                'institution_id' => $institutionId,
                'close_date' => $data['close_date'],
                'attendance_reviewed' => true,
                'outpasses_reviewed' => true,
                'incidents_reviewed' => true,
                'laundry_reviewed' => true,
                'hygiene_checked' => true,
                'hygiene_evidence' => $data['hygiene_evidence'],
                'exceptions_and_actions' => $data['exceptions_and_actions'] ?? null,
                'closed_by' => $request->user()->id,
                'closed_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tagore_hostel_events')->insert([
                'institution_id' => $institutionId,
                'actor_user_id' => $request->user()->id,
                'event_type' => 'HOSTEL_DAILY_CLOSE_RECORDED',
                'subject_type' => 'hostel_daily_close',
                'subject_id' => $closeId,
                'payload_json' => json_encode($snapshot, JSON_THROW_ON_ERROR),
                'occurred_at' => now(),
            ]);
        });
        return redirect()->route('tagore.hostel.daily-close.index', ['institution_id' => $institutionId, 'close_date' => $data['close_date']])
            ->with('success', 'Hostel daily close recorded with the operating snapshot and exception notes.');
    }

    public function myLaundry(Request $request): View
    {
        abort_unless((int) $request->user()->usergroup_id === 6, 403);
        $tickets = DB::table('tagore_hostel_laundry_tickets as l')
            ->join('tagore_institutions as i', 'i.id', '=', 'l.institution_id')
            ->where('l.student_id', $request->user()->id)
            ->whereNull('i.deleted_at')
            ->orderByDesc('l.created_at')
            ->limit(100)
            ->get(['l.*', 'i.display_name as institution_name']);
        return view('tagore.hostel-daily-close.my-laundry', compact('tickets'));
    }

    public function acknowledgeLaundry(Request $request, int $ticketId)
    {
        abort_unless((int) $request->user()->usergroup_id === 6, 403);
        DB::transaction(function () use ($request, $ticketId) {
            $ticket = DB::table('tagore_hostel_laundry_tickets')->where('id', $ticketId)->lockForUpdate()->first();
            abort_unless($ticket && (int) $ticket->student_id === (int) $request->user()->id, 404);
            abort_unless($ticket->status === 'returned', 409, 'Laundry can only be acknowledged after staff mark it returned.');
            abort_if($ticket->resident_acknowledged_at, 409, 'This laundry return has already been acknowledged.');
            DB::table('tagore_hostel_laundry_tickets')->where('id', $ticketId)->update([
                'resident_acknowledged_by' => $request->user()->id,
                'resident_acknowledged_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tagore_hostel_events')->insert([
                'institution_id' => $ticket->institution_id,
                'actor_user_id' => $request->user()->id,
                'event_type' => 'LAUNDRY_RESIDENT_ACKNOWLEDGED',
                'subject_type' => 'laundry_ticket',
                'subject_id' => $ticketId,
                'payload_json' => json_encode(['ticket_no' => $ticket->ticket_no], JSON_THROW_ON_ERROR),
                'occurred_at' => now(),
            ]);
        });
        return back()->with('success', 'Laundry return acknowledged.');
    }
}
