<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Models\Attendance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;

class AttendanceQrController extends Controller
{
    public function index(Request $request): View
    {
        [$roles] = $this->context($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'TEACHER', 'PARENT', 'STUDENT'])->isNotEmpty(), 403);
        $children = collect();
        if ($roles->contains('PARENT')) {
            $children = DB::table('tagore_parent_students as ps')->join('users as u', 'u.id', '=', 'ps.student_id')
                ->where('ps.parent_user_id', $request->user()->id)->where('ps.status', 'active')
                ->where('u.status', 'active')->whereNull('u.deleted_at')->orderBy('u.name')->get(['u.id', 'u.name']);
        }
        return view('tagore.attendance.qr', compact('roles', 'children'));
    }

    public function issue(Request $request)
    {
        [$roles] = $this->context($request);
        abort_unless($roles->contains('PARENT') || $roles->contains('STUDENT'), 403);
        $data = $request->validate(['student_id' => ['nullable', 'integer']]);
        if ($roles->contains('STUDENT')) {
            $studentId = (int) $request->user()->id;
        } else {
            $studentId = (int) ($data['student_id'] ?? 0);
            abort_unless($studentId > 0 && DB::table('tagore_parent_students')
                ->where('parent_user_id', $request->user()->id)->where('student_id', $studentId)
                ->where('status', 'active')->exists(), 403, 'You can issue a pass only for a linked child.');
        }

        $student = DB::table('users')->where('id', $studentId)->where('usergroup_id', 6)
            ->where('status', 'active')->whereNull('deleted_at')->first(['id', 'school_id']);
        abort_unless($student, 404);
        $institution = DB::table('tagore_institutions')->where('school_id', $student->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('id')->first(['id', 'school_id']);
        abort_unless($institution, 422, 'No active institution is mapped to this student.');
        $academic = DB::table('student_academics as sa')->join('academic_years as ay', 'ay.id', '=', 'sa.academic_year_id')
            ->where('sa.school_id', $student->school_id)->where('sa.user_id', $studentId)
            ->where('ay.status', 1)->whereNull('sa.deleted_at')->whereNotNull('sa.standardLink_id')
            ->orderByDesc('ay.start_date')->orderByDesc('sa.id')->first(['sa.academic_year_id', 'sa.standardLink_id']);
        abort_unless($academic, 422, 'The student has no active class assignment for attendance.');

        $token = Str::random(48);
        DB::table('tagore_attendance_qr_tokens')->insert([
            'token_hash' => hash('sha256', $token), 'institution_id' => $institution->id,
            'school_id' => $student->school_id, 'academic_year_id' => $academic->academic_year_id,
            'student_id' => $studentId, 'standard_link_id' => $academic->standardLink_id,
            'issued_by' => $request->user()->id, 'expires_at' => now()->addMinutes(10),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('attendance_qr_token', $token)->with('attendance_qr_student', $studentId)
            ->with('success', 'A single-use attendance pass has been issued. It expires in 10 minutes.');
    }

    public function scan(Request $request)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'TEACHER'])->isNotEmpty(), 403);
        $data = $request->validate([
            'token' => ['required', 'string', 'min:32', 'max:128', 'regex:/^[A-Za-z0-9]+$/'],
            'session' => ['required', 'in:forenoon,afternoon'],
        ]);

        DB::transaction(function () use ($data, $request, $roles, $institutionIds) {
            $pass = DB::table('tagore_attendance_qr_tokens')->where('token_hash', hash('sha256', $data['token']))
                ->lockForUpdate()->first();
            abort_unless($pass && in_array((int) $pass->institution_id, $institutionIds, true), 404);
            abort_unless(!$pass->consumed_at && now()->lt($pass->expires_at), 409, 'Attendance pass is expired or has already been used.');

            if ($roles->contains('TEACHER') && !$roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty()) {
                $classTeacher = DB::table('standards_link')->where('id', $pass->standard_link_id)
                    ->where('school_id', $pass->school_id)->where('class_teacher_id', $request->user()->id)->exists();
                $subjectTeacher = DB::table('class_teacher_links')->where('school_id', $pass->school_id)
                    ->where('teacher_id', $request->user()->id)->where('standardLink_id', $pass->standard_link_id)->exists();
                abort_unless($classTeacher || $subjectTeacher, 403);
            }

            $assignment = DB::table('student_academics')->where('school_id', $pass->school_id)
                ->where('academic_year_id', $pass->academic_year_id)->where('standardLink_id', $pass->standard_link_id)
                ->where('user_id', $pass->student_id)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($assignment, 409, 'Student class assignment is no longer active.');

            $existing = Attendance::query()->where('school_id', $pass->school_id)
                ->where('academic_year_id', $pass->academic_year_id)->where('standardLink_id', $pass->standard_link_id)
                ->where('user_id', $pass->student_id)->whereDate('date', today())->where('session', $data['session'])->first();
            abort_if($existing, 409, 'Attendance has already been recorded for this student and session.');

            $attendance = Attendance::query()->create([
                'school_id' => $pass->school_id, 'academic_year_id' => $pass->academic_year_id,
                'standardLink_id' => $pass->standard_link_id, 'user_id' => $pass->student_id,
                'date' => now(), 'session' => $data['session'], 'status' => 1,
                'reason_id' => null, 'remarks' => 'Present recorded using a verified single-use QR attendance pass.',
                'recorded_by' => $request->user()->id,
            ]);
            DB::table('tagore_attendance_qr_tokens')->where('id', $pass->id)->update([
                'consumed_at' => now(), 'attendance_id' => $attendance->id, 'updated_at' => now(),
            ]);
        }, 3);
        return back()->with('success', 'QR attendance verified and present status recorded.');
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
        }
        return [$roles, $ids];
    }
}
