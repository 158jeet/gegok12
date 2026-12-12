<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StudentLateArrivalController extends Controller
{
    private const MANAGERS = ['OWNER', 'PRINCIPAL', 'COORDINATOR'];

    public function index(Request $request)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(self::MANAGERS)->isNotEmpty(), 403);
        $arrivals = DB::table('tagore_student_late_arrivals as a')
            ->join('tagore_institutions as i', 'i.id', '=', 'a.institution_id')
            ->join('users as s', 's.id', '=', 'a.student_id')
            ->join('users as recorder', 'recorder.id', '=', 'a.recorded_by')
            ->whereIn('a.institution_id', $institutionIds)->whereDate('a.arrival_date', '>=', today()->subDays(30))
            ->orderByDesc('a.arrival_date')->orderByDesc('a.arrived_at')->limit(300)
            ->get(['a.*', 'i.display_name as institution_name', 's.name as student_name', 'recorder.name as recorder_name']);
        $institutions = DB::table('tagore_institutions')->whereIn('id', $institutionIds)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('display_name')->get(['id', 'display_name', 'school_id']);
        $schoolIds = $institutions->pluck('school_id')->unique()->all();
        $students = DB::table('student_academics as sa')->join('users as u', 'u.id', '=', 'sa.user_id')
            ->whereIn('u.school_id', $schoolIds)->where('u.usergroup_id', 6)->where('u.status', 'active')
            ->whereNull('u.deleted_at')->whereNull('sa.deleted_at')->distinct()->orderBy('u.name')->limit(1500)
            ->get(['u.id', 'u.name', 'u.school_id']);
        return view('tagore.attendance.late-arrivals', compact('arrivals', 'institutions', 'students'));
    }

    public function store(Request $request)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(self::MANAGERS)->isNotEmpty(), 403);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'student_id' => ['required', 'integer'],
            'arrival_date' => ['required', 'date', 'before_or_equal:today'],
            'session' => ['required', 'in:forenoon,afternoon'],
            'expected_at' => ['required', 'date_format:H:i'],
            'arrived_at' => ['required', 'date_format:H:i'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        abort_unless(in_array((int) $data['institution_id'], $institutionIds, true), 403);
        $institution = DB::table('tagore_institutions')->where('id', $data['institution_id'])
            ->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($institution, 404);
        $student = DB::table('users as u')->join('student_academics as sa', 'sa.user_id', '=', 'u.id')
            ->where('u.id', $data['student_id'])->where('u.school_id', $institution->school_id)
            ->where('u.usergroup_id', 6)->where('u.status', 'active')->whereNull('u.deleted_at')
            ->whereNull('sa.deleted_at')->first(['u.id']);
        abort_unless($student, 404, 'Student is not actively enrolled in this institution.');

        $expected = Carbon::parse($data['arrival_date'].' '.$data['expected_at']);
        $arrived = Carbon::parse($data['arrival_date'].' '.$data['arrived_at']);
        $minutesLate = (int) $expected->diffInMinutes($arrived, false);
        if ($minutesLate <= 0) {
            throw ValidationException::withMessages(['arrived_at' => 'Arrival time must be later than the expected time.']);
        }
        abort_if($minutesLate > 1440, 422, 'The recorded arrival time is outside the valid school day.');

        try {
            DB::transaction(function () use ($data, $minutesLate, $request) {
                $arrivalId = DB::table('tagore_student_late_arrivals')->insertGetId([
                    'institution_id' => $data['institution_id'], 'student_id' => $data['student_id'],
                    'arrival_date' => $data['arrival_date'], 'session' => $data['session'],
                    'expected_at' => $data['expected_at'], 'arrived_at' => $data['arrived_at'],
                    'minutes_late' => $minutesLate, 'reason' => $data['reason'] ?? null,
                    'recorded_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('tagore_student_late_arrival_events')->insert([
                    'late_arrival_id' => $arrivalId, 'institution_id' => $data['institution_id'],
                    'performed_by' => $request->user()->id, 'event_type' => 'recorded',
                    'details_json' => json_encode([
                        'student_id' => (int) $data['student_id'], 'arrival_date' => $data['arrival_date'],
                        'session' => $data['session'], 'minutes_late' => $minutesLate,
                    ]), 'created_at' => now(), 'updated_at' => now(),
                ]);
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique')) {
                throw ValidationException::withMessages(['student_id' => 'A late arrival is already recorded for this student, date and session.']);
            }
            throw $exception;
        }
        return back()->with('success', 'Late arrival recorded. A parent alert will be delivered in-app by the scheduled notification job.');
    }

    private function context(Request $request): array
    {
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $request->user()->id)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
        if ($roles->contains('OWNER')) {
            $ids = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
        } else {
            $ids = DB::table('tagore_user_roles')->where('user_id', $request->user()->id)->where('status', 'active')
                ->whereNotNull('institution_id')->where(fn ($q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', today()))
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
                ->pluck('institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        }
        return [$roles, $ids];
    }
}
