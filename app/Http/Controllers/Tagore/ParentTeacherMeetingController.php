<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class ParentTeacherMeetingController extends Controller
{
    public function index(Request $request): View
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'TEACHER', 'PARENT', 'STUDENT'])->isNotEmpty(), 403);

        $children = collect();
        if ($roles->contains('PARENT')) {
            $children = DB::table('tagore_parent_students as ps')->join('users as u', 'u.id', '=', 'ps.student_id')
                ->where('ps.parent_user_id', $request->user()->id)->where('ps.status', 'active')
                ->where('u.status', 'active')->whereNull('u.deleted_at')->orderBy('u.name')
                ->get(['u.id', 'u.name', 'u.school_id']);
        } elseif ($roles->contains('STUDENT')) {
            $children = DB::table('users')->where('id', $request->user()->id)->get(['id', 'name', 'school_id']);
        }

        if ($children->isNotEmpty()) {
            $classIds = DB::table('student_academics')->whereIn('user_id', $children->pluck('id'))
                ->whereNull('deleted_at')->whereNotNull('standardLink_id')->pluck('standardLink_id')->unique()->all();
            $meetings = DB::table('tagore_parent_teacher_meetings as m')
                ->join('tagore_institutions as i', 'i.id', '=', 'm.institution_id')
                ->join('users as t', 't.id', '=', 'm.teacher_id')
                ->whereIn('m.standard_link_id', $classIds)->whereIn('m.institution_id', $institutionIds)
                ->where('m.status', 'published')->where('m.ends_at', '>=', now())->orderBy('m.starts_at')
                ->get(['m.*', 'i.display_name as institution_name', 't.name as teacher_name']);
        } else {
            $query = DB::table('tagore_parent_teacher_meetings as m')
                ->join('tagore_institutions as i', 'i.id', '=', 'm.institution_id')
                ->join('users as t', 't.id', '=', 'm.teacher_id')
                ->whereIn('m.institution_id', $institutionIds)->where('m.status', 'published')->orderByDesc('m.starts_at');
            if ($roles->contains('TEACHER') && !$roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty()) {
                $query->where('m.teacher_id', $request->user()->id);
            }
            $meetings = $query->limit(100)->get(['m.*', 'i.display_name as institution_name', 't.name as teacher_name']);
        }

        $meetingIds = $meetings->pluck('id');
        $slots = DB::table('tagore_parent_teacher_meeting_slots as s')->whereIn('s.meeting_id', $meetingIds)
            ->where('s.status', 'open')
            ->select('s.*')
            ->selectSub(function ($query) {
                $query->from('tagore_parent_teacher_meeting_bookings as b')
                    ->selectRaw('COUNT(*)')->whereColumn('b.slot_id', 's.id')->where('b.status', 'booked');
            }, 'booked_count')
            ->orderBy('s.starts_at')->get()->groupBy('meeting_id');
        $bookingQuery = DB::table('tagore_parent_teacher_meeting_bookings as b')
            ->join('users as p', 'p.id', '=', 'b.parent_user_id')->join('users as s', 's.id', '=', 'b.student_id')
            ->whereIn('b.meeting_id', $meetingIds)->whereIn('b.status', ['booked', 'completed', 'no_show']);
        if ($roles->contains('PARENT') || $roles->contains('STUDENT')) {
            $bookingQuery->where('b.parent_user_id', $request->user()->id);
        } elseif ($roles->contains('TEACHER') && !$roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty()) {
            $bookingQuery->whereExists(function ($query) use ($request) {
                $query->selectRaw('1')->from('tagore_parent_teacher_meetings as m')
                    ->whereColumn('m.id', 'b.meeting_id')->where('m.teacher_id', $request->user()->id);
            });
        }
        $bookings = $bookingQuery->orderBy('b.created_at')
            ->get(['b.*', 'p.name as parent_name', 's.name as student_name'])->groupBy('meeting_id');

        $institutions = DB::table('tagore_institutions')->whereIn('id', $institutionIds)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('display_name')->get(['id', 'display_name', 'school_id']);
        $classes = collect();
        $teachers = collect();
        if ($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'TEACHER'])->isNotEmpty()) {
            $classes = DB::table('standards_link as sl')->join('tagore_institutions as i', 'i.school_id', '=', 'sl.school_id')
                ->whereIn('i.id', $institutionIds)->where('sl.status', 1)->whereNull('sl.deleted_at')
                ->orderBy('i.display_name')->orderBy('sl.standard_id')
                ->get(['sl.id', 'sl.school_id', 'sl.academic_year_id', 'sl.standard_id', 'sl.section_id', 'i.id as institution_id', 'i.display_name as institution_name']);
            $teachers = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                ->join('users as u', 'u.id', '=', 'ur.user_id')->whereIn('ur.institution_id', $institutionIds)
                ->where('r.code', 'TEACHER')->where('ur.status', 'active')->where('r.status', 'active')
                ->where('u.status', 'active')->whereNull('u.deleted_at')->distinct()->orderBy('u.name')
                ->get(['u.id', 'u.name', 'ur.institution_id']);
        }

        return view('tagore.meetings.index', compact('roles', 'meetings', 'slots', 'bookings', 'institutions', 'classes', 'teachers', 'children'));
    }

    public function store(Request $request)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'TEACHER'])->isNotEmpty(), 403);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'], 'academic_year_id' => ['required', 'integer'],
            'standard_link_id' => ['required', 'integer'], 'teacher_id' => ['required', 'integer'],
            'title' => ['required', 'string', 'max:190'], 'agenda' => ['nullable', 'string', 'max:4000'],
            'location' => ['nullable', 'string', 'max:190'], 'starts_at' => ['required', 'date', 'after:now'],
            'ends_at' => ['required', 'date', 'after:starts_at'], 'slot_minutes' => ['required', 'integer', 'between:5,60'],
        ]);
        abort_unless(in_array((int) $data['institution_id'], $institutionIds, true), 403);
        $institution = DB::table('tagore_institutions')->where('id', $data['institution_id'])
            ->where('status', 'active')->whereNull('deleted_at')->first(['id', 'school_id']);
        abort_unless($institution, 404);
        abort_unless(DB::table('academic_years')->where('id', $data['academic_year_id'])
            ->where('school_id', $institution->school_id)->where('status', 1)->whereNull('deleted_at')->exists(),
            422, 'Academic year does not belong to this institution.');
        abort_unless(DB::table('standards_link')->where('id', $data['standard_link_id'])
            ->where('school_id', $institution->school_id)->where('academic_year_id', $data['academic_year_id'])
            ->where('status', 1)->whereNull('deleted_at')->exists(), 422,
            'Class and section do not belong to the selected academic year.');
        $classTeacher = DB::table('standards_link')->where('id', $data['standard_link_id'])
            ->where('school_id', $institution->school_id)->where('class_teacher_id', $data['teacher_id'])->exists();
        $subjectTeacher = DB::table('class_teacher_links')->where('school_id', $institution->school_id)
            ->where('standardLink_id', $data['standard_link_id'])->where('teacher_id', $data['teacher_id'])->exists();
        abort_unless($classTeacher || $subjectTeacher, 422, 'Selected teacher must be assigned to this class.');

        $teacherAssignment = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $data['teacher_id'])->where('ur.institution_id', $institution->id)
            ->where('r.code', 'TEACHER')->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();
        abort_unless($teacherAssignment, 422, 'Selected teacher must have an active Teacher role in this institution.');
        if ($roles->contains('TEACHER') && !$roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty()) {
            abort_unless((int) $data['teacher_id'] === (int) $request->user()->id, 403);
        }

        $start = Carbon::parse($data['starts_at']);
        $end = Carbon::parse($data['ends_at']);
        $duration = $start->diffInMinutes($end);
        $slotMinutes = (int) $data['slot_minutes'];
        abort_unless($duration > 0 && $duration % $slotMinutes === 0 && $duration / $slotMinutes <= 60,
            422, 'Meeting duration must divide evenly into no more than 60 booking slots.');

        DB::transaction(function () use ($data, $request, $start, $end, $slotMinutes) {
            $meetingId = DB::table('tagore_parent_teacher_meetings')->insertGetId([
                'institution_id' => $data['institution_id'], 'academic_year_id' => $data['academic_year_id'],
                'standard_link_id' => $data['standard_link_id'], 'teacher_id' => $data['teacher_id'],
                'title' => $data['title'], 'agenda' => $data['agenda'] ?? null, 'location' => $data['location'] ?? null,
                'starts_at' => $start, 'ends_at' => $end, 'slot_minutes' => $slotMinutes,
                'status' => 'published', 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            for ($cursor = $start->copy(); $cursor->lt($end); $cursor->addMinutes($slotMinutes)) {
                DB::table('tagore_parent_teacher_meeting_slots')->insert([
                    'meeting_id' => $meetingId, 'starts_at' => $cursor->copy(),
                    'ends_at' => $cursor->copy()->addMinutes($slotMinutes), 'capacity' => 1,
                    'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        });
        return back()->with('success', 'Parent-teacher meeting published and booking slots generated.');
    }

    public function book(Request $request, int $slotId)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->contains('PARENT'), 403);
        $data = $request->validate(['student_id' => ['required', 'integer'], 'parent_notes' => ['nullable', 'string', 'max:1000']]);
        abort_unless(DB::table('tagore_parent_students')->where('parent_user_id', $request->user()->id)
            ->where('student_id', $data['student_id'])->where('status', 'active')->exists(), 403,
            'You can only book a meeting for a linked child.');

        DB::transaction(function () use ($slotId, $data, $request, $institutionIds) {
            $slot = DB::table('tagore_parent_teacher_meeting_slots')->where('id', $slotId)->lockForUpdate()->first();
            abort_unless($slot && $slot->status === 'open' && Carbon::parse($slot->starts_at)->isFuture(), 404);
            $meeting = DB::table('tagore_parent_teacher_meetings')->where('id', $slot->meeting_id)
                ->whereIn('institution_id', $institutionIds)->where('status', 'published')->first();
            abort_unless($meeting, 404);
            $studentAcademic = DB::table('student_academics')->where('school_id', function ($query) use ($meeting) {
                $query->select('school_id')->from('tagore_institutions')->where('id', $meeting->institution_id);
            })->where('user_id', $data['student_id'])->where('academic_year_id', $meeting->academic_year_id)
                ->where('standardLink_id', $meeting->standard_link_id)->whereNull('deleted_at')->exists();
            abort_unless($studentAcademic, 403, 'The selected child is not enrolled in this meeting class.');
            abort_if(DB::table('tagore_parent_teacher_meeting_bookings')->where('meeting_id', $meeting->id)
                ->where('student_id', $data['student_id'])->whereIn('status', ['booked', 'completed'])->exists(),
                409, 'This child already has a booking for this meeting.');
            $booked = DB::table('tagore_parent_teacher_meeting_bookings')->where('slot_id', $slotId)->where('status', 'booked')->count();
            abort_if($booked >= (int) $slot->capacity, 409, 'This meeting slot is already full.');
            $previous = DB::table('tagore_parent_teacher_meeting_bookings')->where('meeting_id', $meeting->id)
                ->where('student_id', $data['student_id'])->lockForUpdate()->first();
            if ($previous) {
                abort_unless($previous->status === 'cancelled', 409, 'This child already has an active or completed booking for this meeting.');
                DB::table('tagore_parent_teacher_meeting_bookings')->where('id', $previous->id)->update([
                    'slot_id' => $slotId, 'parent_user_id' => $request->user()->id,
                    'parent_notes' => $data['parent_notes'] ?? null, 'status' => 'booked',
                    'decided_by' => null, 'decided_at' => null, 'updated_at' => now(),
                ]);
            } else {
                DB::table('tagore_parent_teacher_meeting_bookings')->insert([
                    'institution_id' => $meeting->institution_id, 'meeting_id' => $meeting->id, 'slot_id' => $slotId,
                    'parent_user_id' => $request->user()->id, 'student_id' => $data['student_id'],
                    'parent_notes' => $data['parent_notes'] ?? null, 'status' => 'booked',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }, 3);
        return back()->with('success', 'Meeting slot booked for your child.');
    }

    public function cancel(Request $request, int $bookingId)
    {
        [$roles, $institutionIds] = $this->context($request);
        DB::transaction(function () use ($bookingId, $request, $roles, $institutionIds) {
            $booking = DB::table('tagore_parent_teacher_meeting_bookings')->where('id', $bookingId)->lockForUpdate()->first();
            abort_unless($booking && in_array((int) $booking->institution_id, $institutionIds, true), 404);
            if ($roles->contains('PARENT')) abort_unless((int) $booking->parent_user_id === (int) $request->user()->id, 403);
            else abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);
            abort_unless($booking->status === 'booked', 422, 'Only active bookings can be cancelled.');
            $slot = DB::table('tagore_parent_teacher_meeting_slots')->where('id', $booking->slot_id)->first();
            abort_unless($slot && Carbon::parse($slot->starts_at)->isFuture(), 422, 'A meeting that has started cannot be cancelled from the portal.');
            DB::table('tagore_parent_teacher_meeting_bookings')->where('id', $bookingId)->update(['status' => 'cancelled', 'updated_at' => now()]);
        });
        return back()->with('success', 'Meeting booking cancelled.');
    }

    public function decide(Request $request, int $bookingId)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'TEACHER'])->isNotEmpty(), 403);
        $data = $request->validate(['decision' => ['required', 'in:completed,no_show']]);
        $booking = DB::table('tagore_parent_teacher_meeting_bookings as b')
            ->join('tagore_parent_teacher_meetings as m', 'm.id', '=', 'b.meeting_id')
            ->where('b.id', $bookingId)->whereIn('b.institution_id', $institutionIds)
            ->join('tagore_parent_teacher_meeting_slots as s', 's.id', '=', 'b.slot_id')
            ->first(['b.id', 'b.status', 'm.teacher_id', 's.ends_at as slot_ends_at']);
        abort_unless($booking, 404);
        if ($roles->contains('TEACHER') && !$roles->intersect(['OWNER', 'PRINCIPAL'])->isNotEmpty()) {
            abort_unless((int) $booking->teacher_id === (int) $request->user()->id, 403);
        }
        abort_unless($booking->status === 'booked', 422, 'Only active bookings can be completed.');
        abort_unless(Carbon::parse($booking->slot_ends_at)->lte(now()), 422, 'A meeting slot cannot be marked complete before it ends.');
        DB::table('tagore_parent_teacher_meeting_bookings')->where('id', $bookingId)->update([
            'status' => $data['decision'], 'decided_by' => $request->user()->id,
            'decided_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('success', 'Meeting attendance status recorded.');
    }

    private function context(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
        if ($roles->contains('OWNER')) {
            $ids = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
                ->pluck('id')->map(fn ($id) => (int) $id)->all();
        } else {
            $ids = DB::table('tagore_user_roles')->where('user_id', $userId)->where('status', 'active')
                ->whereNotNull('institution_id')->pluck('institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
            if ($roles->contains('PARENT')) {
                $schoolIds = DB::table('tagore_parent_students as ps')->join('users as u', 'u.id', '=', 'ps.student_id')
                    ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')->pluck('u.school_id')->unique();
                $ids = array_values(array_unique(array_merge($ids, DB::table('tagore_institutions')
                    ->whereIn('school_id', $schoolIds)->where('status', 'active')->whereNull('deleted_at')
                    ->pluck('id')->map(fn ($id) => (int) $id)->all())));
            }
            if ($roles->contains('STUDENT')) {
                $ids = array_values(array_unique(array_merge($ids, DB::table('tagore_institutions')
                    ->where('school_id', $request->user()->school_id)->where('status', 'active')->whereNull('deleted_at')
                    ->pluck('id')->map(fn ($id) => (int) $id)->all())));
            }
        }
        return [$roles, $ids];
    }
}
