<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AttendanceCorrectionController extends Controller
{
    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        $isManager = $roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR'])->isNotEmpty();
        $isParent = $roles->contains('PARENT');
        $isStudent = $roles->contains('STUDENT');
        abort_unless($isManager || $isParent || $isStudent, 403);

        $institutionIds = $this->managerInstitutionIds($userId, $roles);
        $studentIds = collect();
        if ($isParent) {
            $studentIds = DB::table('tagore_parent_students')->where('parent_user_id', $userId)
                ->where('status', 'active')->pluck('student_id')->map(fn ($id) => (int) $id)->unique()->values();
        } elseif ($isStudent) {
            $studentIds = collect([$userId]);
        }

        $attendanceQuery = DB::table('attendances as a')
            ->join('users as student', 'student.id', '=', 'a.user_id')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'a.school_id')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->whereNull('a.deleted_at')->whereDate('a.date', '<=', today());
        if ($isManager) {
            $attendanceQuery->whereIn('i.id', $institutionIds);
        } else {
            $attendanceQuery->whereIn('a.user_id', $studentIds);
        }
        $attendanceRecords = $attendanceQuery->orderByDesc('a.date')->orderByDesc('a.id')->limit(200)
            ->get(['a.id', 'a.user_id as student_id', 'a.date', 'a.session', 'a.status', 'a.reason_id', 'a.remarks', 'student.name as student_name', 'i.id as institution_id', 'i.display_name as institution_name']);

        $requestQuery = DB::table('tagore_attendance_correction_requests as c')
            ->join('users as student', 'student.id', '=', 'c.student_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'c.institution_id')
            ->leftJoin('users as requester', 'requester.id', '=', 'c.requested_by')
            ->leftJoin('users as decider', 'decider.id', '=', 'c.decided_by');
        if ($isManager) {
            $requestQuery->whereIn('c.institution_id', $institutionIds);
        } else {
            $requestQuery->where(function ($query) use ($userId) {
                $query->where('c.parent_user_id', $userId)->orWhere('c.requested_by', $userId);
            });
        }
        $correctionRequests = $requestQuery->orderByDesc('c.id')->limit(200)
            ->get(['c.*', 'student.name as student_name', 'i.display_name as institution_name', 'requester.name as requester_name', 'decider.name as decider_name']);

        $reasons = DB::table('absent_reasons')->where('status', 1)->whereNull('deleted_at')->orderBy('title')->get(['id', 'title']);

        return view('tagore.attendance-corrections.index', compact(
            'roles', 'isManager', 'isParent', 'isStudent', 'attendanceRecords', 'correctionRequests', 'reasons'
        ));
    }

    public function store(Request $request)
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        abort_unless($roles->contains('PARENT') || $roles->contains('STUDENT'), 403);
        $data = $request->validate([
            'attendance_id' => ['required', 'integer'],
            'requested_status' => ['required', 'in:0,1'],
            'requested_reason_id' => ['nullable', 'integer', 'exists:absent_reasons,id'],
            'requested_remarks' => ['nullable', 'string', 'max:1000'],
        ]);

        $attendance = DB::table('attendances as a')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'a.school_id')
            ->where('a.id', $data['attendance_id'])->whereNull('a.deleted_at')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->first(['a.*', 'i.id as institution_id']);
        abort_unless($attendance && Carbon::parse($attendance->date)->lte(today()->endOfDay()), 404);

        $parentUserId = null;
        if ($roles->contains('PARENT')) {
            abort_unless(DB::table('tagore_parent_students')->where('parent_user_id', $userId)
                ->where('student_id', $attendance->user_id)->where('status', 'active')->exists(), 403,
                'You can request a correction only for a child linked to your parent account.');
            $parentUserId = $userId;
        } else {
            abort_unless((int) $attendance->user_id === $userId, 403, 'Students can request corrections only for their own attendance.');
        }

        $requestedStatus = (int) $data['requested_status'];
        if ($requestedStatus === (int) $attendance->status
            && (int) ($data['requested_reason_id'] ?? 0) === (int) ($attendance->reason_id ?? 0)
            && trim((string) ($data['requested_remarks'] ?? '')) === trim((string) ($attendance->remarks ?? ''))) {
            throw ValidationException::withMessages(['attendance_id' => 'The requested correction does not change the existing attendance record.']);
        }

        if (!empty($data['requested_reason_id'])) {
            abort_unless(DB::table('absent_reasons')->where('id', $data['requested_reason_id'])
                ->where('status', 1)->whereNull('deleted_at')->exists(), 422, 'The selected absence reason is inactive.');
        }

        DB::transaction(function () use ($attendance, $data, $userId, $parentUserId, $requestedStatus) {
            $lockedAttendance = DB::table('attendances')->where('id', $attendance->id)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($lockedAttendance, 404);
            abort_if(DB::table('tagore_attendance_correction_requests')->where('attendance_id', $attendance->id)
                ->where('status', 'pending')->exists(), 409, 'A correction request is already pending for this attendance record.');

            DB::table('tagore_attendance_correction_requests')->insert([
                'institution_id' => $attendance->institution_id,
                'attendance_id' => $attendance->id,
                'student_id' => $attendance->user_id,
                'requested_by' => $userId,
                'parent_user_id' => $parentUserId,
                'original_status' => (int) $lockedAttendance->status,
                'requested_status' => $requestedStatus,
                'original_reason_id' => $lockedAttendance->reason_id,
                'requested_reason_id' => $requestedStatus === 1 ? null : ($data['requested_reason_id'] ?? null),
                'original_remarks' => $lockedAttendance->remarks,
                'requested_remarks' => $data['requested_remarks'] ?? null,
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);

        return back()->with('success', 'Attendance correction submitted for Principal / Owner review. The original attendance is unchanged until approval.');
    }

    public function decide(Request $request, int $correctionId)
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'decision_notes' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($correctionId, $userId, $roles, $data) {
            $correction = DB::table('tagore_attendance_correction_requests')->where('id', $correctionId)->lockForUpdate()->first();
            abort_unless($correction, 404);
            $this->authorizeInstitution($userId, $roles, (int) $correction->institution_id);
            abort_unless($correction->status === 'pending', 409, 'Only pending attendance corrections can be decided.');
            abort_if((int) $correction->requested_by === $userId, 403, 'A requester cannot approve their own attendance correction.');

            if ($data['decision'] === 'approved') {
                $attendance = DB::table('attendances')->where('id', $correction->attendance_id)
                    ->where('user_id', $correction->student_id)->whereNull('deleted_at')->lockForUpdate()->first();
                abort_unless($attendance, 404, 'The original attendance record no longer exists.');
                abort_if((int) $attendance->status !== (int) $correction->original_status
                    || (int) ($attendance->reason_id ?? 0) !== (int) ($correction->original_reason_id ?? 0)
                    || (string) ($attendance->remarks ?? '') !== (string) ($correction->original_remarks ?? ''), 409,
                    'The attendance record changed after the correction was requested. Review the current record before making a new request.');
                DB::table('attendances')->where('id', $attendance->id)->update([
                    'status' => (int) $correction->requested_status,
                    'reason_id' => $correction->requested_status ? null : $correction->requested_reason_id,
                    'remarks' => $correction->requested_remarks,
                    'updated_at' => now(),
                ]);
            }

            DB::table('tagore_attendance_correction_requests')->where('id', $correctionId)->update([
                'status' => $data['decision'],
                'decided_by' => $userId,
                'decided_at' => now(),
                'decision_notes' => $data['decision_notes'] ?? null,
                'updated_at' => now(),
            ]);

            $recipients = collect([$correction->requested_by, $correction->parent_user_id])
                ->merge(DB::table('tagore_parent_students')->where('student_id', $correction->student_id)
                    ->where('status', 'active')->pluck('parent_user_id'))
                ->filter()->unique()->values();
            $studentName = DB::table('users')->where('id', $correction->student_id)->value('name') ?: 'Student';
            foreach ($recipients as $recipientId) {
                DB::table('notifications')->insert([
                    'id' => (string) Str::uuid(),
                    'type' => \App\Notifications\NewMessageNotification::class,
                    'notifiable_type' => User::class,
                    'notifiable_id' => $recipientId,
                    'data' => json_encode(['data' => [
                        'title' => 'Attendance correction '.$data['decision'],
                        'message' => 'The attendance correction request for '.$studentName.' has been '.$data['decision'].'.',
                        'url' => '/tagore/attendance/corrections',
                    ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'read_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }, 3);

        return back()->with('success', 'Attendance correction decision recorded.');
    }

    private function roles(int $userId)
    {
        return DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
    }

    private function managerInstitutionIds(int $userId, $roles): array
    {
        if ($roles->contains('OWNER') && DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->whereNull('ur.institution_id')->where('ur.status', 'active')->where('r.status', 'active')->where('r.code', 'OWNER')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists()) {
            return DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
        }
        return DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR'])->whereNotNull('ur.institution_id')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private function authorizeInstitution(int $userId, $roles, int $institutionId): void
    {
        if ($roles->contains('OWNER') && in_array($institutionId, $this->managerInstitutionIds($userId, $roles), true)) return;
        $allowed = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.institution_id', $institutionId)->where('ur.status', 'active')
            ->where('r.status', 'active')->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR'])
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();
        abort_unless($allowed, 403);
    }
}
