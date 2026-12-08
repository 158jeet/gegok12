<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class HomeworkWorkflowController extends Controller
{
    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        $isManager = $roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR'])->isNotEmpty();
        $isTeacher = $roles->contains('TEACHER');
        $isParent = $roles->contains('PARENT');
        $isStudent = $roles->contains('STUDENT');
        abort_unless($isManager || $isTeacher || $isParent || $isStudent, 403);

        $institutionIds = $this->institutionIds($userId, $roles);
        $studentIds = $isParent
            ? DB::table('tagore_parent_students')->where('parent_user_id', $userId)->where('status', 'active')->pluck('student_id')->map(fn ($id) => (int) $id)->unique()->values()
            : ($isStudent ? collect([$userId]) : collect());

        $homeworkQuery = DB::table('homeworks as h')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'h.school_id')
            ->join('standards_link as sl', 'sl.id', '=', 'h.standardLink_id')
            ->leftJoin('subjects as s', 's.id', '=', 'h.subject_id')
            ->leftJoin('users as teacher', 'teacher.id', '=', 'h.teacher_id')
            ->leftJoin('homework_approvals as ha', function ($join) { $join->on('ha.homework_id', '=', 'h.id')->whereNull('ha.deleted_at'); })
            ->where('i.status', 'active')->whereNull('i.deleted_at')->whereNull('h.deleted_at');
        if ($isManager) {
            $homeworkQuery->whereIn('i.id', $institutionIds);
        } elseif ($isTeacher) {
            $homeworkQuery->whereIn('i.id', $institutionIds)->where(function ($query) use ($userId) {
                $query->where('h.teacher_id', $userId)->orWhere('sl.class_teacher_id', $userId);
            });
        } else {
            $homeworkQuery->where('h.status', 'publish')
                ->join('student_academics as sa', function ($join) use ($studentIds) {
                    $join->on('sa.school_id', '=', 'h.school_id')
                        ->on('sa.academic_year_id', '=', 'h.academic_year_id')
                        ->on('sa.standardLink_id', '=', 'h.standardLink_id')
                        ->whereIn('sa.user_id', $studentIds)->whereNull('sa.deleted_at');
                });
        }
        $homeworks = $homeworkQuery->orderByDesc('h.date')->limit(250)->get([
            'h.id', 'h.school_id', 'h.academic_year_id', 'h.standardLink_id', 'h.subject_id',
            'h.teacher_id', 'h.created_by', 'h.description', 'h.date', 'h.submission_date', 'h.status', 'h.max_marks', 'ha.status as approval_status',
            'i.id as institution_id', 'i.display_name as institution_name', 's.name as subject_name',
            'teacher.name as teacher_name', 'sl.class_teacher_id',
        ]);

        $homeworkIds = $homeworks->pluck('id');
        $submissionsQuery = DB::table('student_homework as sh')
            ->join('homeworks as h', 'h.id', '=', 'sh.homework_id')
            ->join('users as student', 'student.id', '=', 'sh.user_id')
            ->whereIn('sh.homework_id', $homeworkIds)->whereNull('sh.deleted_at');
        if (!$isManager && !$isTeacher) {
            $submissionsQuery->whereIn('sh.user_id', $studentIds);
        }
        $submissions = $submissionsQuery->orderByDesc('sh.submitted_on')
            ->get(['sh.*', 'student.name as student_name', 'h.description as homework_description']);

        $institutions = DB::table('tagore_institutions')->whereIn('id', $institutionIds)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('display_name')->get(['id', 'display_name', 'school_id']);
        $schoolIds = $institutions->pluck('school_id')->unique()->values();
        $academicYears = DB::table('academic_years')->whereIn('school_id', $schoolIds)
            ->where('status', 1)->whereNull('deleted_at')->orderByDesc('start_date')->get(['id', 'school_id', 'name']);
        $classLinksQuery = DB::table('standards_link')->whereIn('school_id', $schoolIds)
            ->where('status', 1)->whereNull('deleted_at');
        if ($isTeacher && !$isManager) $classLinksQuery->where('class_teacher_id', $userId);
        $classLinks = $classLinksQuery->orderBy('school_id')->orderBy('standard_id')->get(['id', 'school_id', 'academic_year_id', 'standard_id', 'section_id']);
        $subjects = DB::table('subjects')->whereIn('school_id', $schoolIds)->orderBy('name')->get(['id', 'school_id', 'name']);
        $children = $isParent ? DB::table('tagore_parent_students as ps')->join('users as u', 'u.id', '=', 'ps.student_id')
            ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')->where('u.status', 'active')->whereNull('u.deleted_at')
            ->orderBy('u.name')->get(['u.id', 'u.name']) : collect();
        $teachers = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('users as u', 'u.id', '=', 'ur.user_id')->whereIn('ur.institution_id', $institutionIds)
            ->where('ur.status', 'active')->where('r.status', 'active')->where('r.code', 'TEACHER')
            ->where('u.status', 'active')->whereNull('u.deleted_at')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->orderBy('u.name')->get(['u.id', 'u.name', 'ur.institution_id']);

        return view('tagore.homework.index', compact(
            'roles', 'isManager', 'isTeacher', 'isParent', 'isStudent', 'homeworks', 'submissions',
            'institutions', 'academicYears', 'classLinks', 'subjects', 'studentIds', 'children', 'teachers'
        ));
    }

    public function store(Request $request)
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        $isManager = $roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR'])->isNotEmpty();
        abort_unless($isManager || $roles->contains('TEACHER'), 403);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'academic_year_id' => ['required', 'integer'],
            'standard_link_id' => ['required', 'integer'],
            'subject_id' => ['nullable', 'integer'],
            'teacher_id' => ['nullable', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:10000'],
            'date' => ['required', 'date'],
            'submission_date' => ['required', 'date', 'after_or_equal:date'],
            'max_marks' => ['required', 'numeric', 'gt:0', 'max:100000'],
        ]);

        $institution = DB::table('tagore_institutions')->where('id', $data['institution_id'])
            ->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($institution, 404);
        $this->authorizeInstitution($userId, $roles, (int) $institution->id);
        $year = DB::table('academic_years')->where('id', $data['academic_year_id'])
            ->where('school_id', $institution->school_id)->where('status', 1)->whereNull('deleted_at')->first();
        abort_unless($year, 422, 'Select an active academic year for this institution.');
        $class = DB::table('standards_link')->where('id', $data['standard_link_id'])
            ->where('school_id', $institution->school_id)->where('academic_year_id', $year->id)
            ->where('status', 1)->whereNull('deleted_at')->first();
        abort_unless($class, 422, 'Select an active class and section in the chosen academic year.');
        if (!empty($data['subject_id'])) {
            abort_unless(DB::table('subjects')->where('id', $data['subject_id'])->where('school_id', $institution->school_id)->exists(), 422, 'Subject does not belong to this institution.');
        }
        if (!$isManager) {
            abort_unless((int) $class->class_teacher_id === $userId, 403, 'Teachers can create homework only for classes assigned to them.');
        }
        $teacherId = $isManager ? (int) ($data['teacher_id'] ?? $class->class_teacher_id ?? 0) : $userId;
        $teacherId = $teacherId > 0 ? $teacherId : null;
        abort_unless($teacherId, 422, 'Assign a responsible teacher or set the class teacher before creating homework.');
        if ($teacherId) {
            abort_unless(DB::table('users')->where('id', $teacherId)->where('school_id', $institution->school_id)->whereNull('deleted_at')->exists(), 422, 'Assigned teacher must belong to this institution.');
            $isAssignedTeacher = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                ->where('ur.user_id', $teacherId)->where('ur.institution_id', $institution->id)->where('ur.status', 'active')
                ->where('r.status', 'active')->where('r.code', 'TEACHER')
                ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
                ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();
            abort_unless($isAssignedTeacher || (int) $class->class_teacher_id === $teacherId, 422, 'Assigned teacher must hold the Teacher role at this institution or be the class teacher.');
        }

        $homeworkId = DB::transaction(function () use ($data, $institution, $teacherId, $userId) {
            $id = DB::table('homeworks')->insertGetId([
                'school_id' => $institution->school_id,
                'academic_year_id' => $data['academic_year_id'],
                'standardLink_id' => $data['standard_link_id'],
                'subject_id' => $data['subject_id'] ?? null,
                'teacher_id' => $teacherId,
                'description' => $data['description'],
                'date' => $data['date'],
                'submission_date' => $data['submission_date'],
                'max_marks' => $data['max_marks'],
                'created_by' => $userId,
                'updated_by' => $userId,
                'status' => 'draft',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('homework_approvals')->insert([
                'homework_id' => $id,
                'comments' => null,
                'status' => 'pending',
                'approved_by' => null,
                'approved_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            return $id;
        }, 3);

        return back()->with('success', 'Homework #'.$homeworkId.' saved as draft and sent for Principal / Owner approval.');
    }

    public function decide(Request $request, int $homeworkId)
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'comments' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($homeworkId, $userId, $roles, $data) {
            $homework = DB::table('homeworks')->where('id', $homeworkId)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($homework, 404);
            $institution = DB::table('tagore_institutions')->where('school_id', $homework->school_id)
                ->where('status', 'active')->whereNull('deleted_at')->first();
            abort_unless($institution, 404);
            $this->authorizeInstitution($userId, $roles, (int) $institution->id);
            abort_if((int) $homework->created_by === $userId, 403, 'The homework creator cannot approve their own homework.');
            abort_unless($homework->status === 'draft', 409, 'Only draft homework can be approved or rejected.');

            $approval = DB::table('homework_approvals')->where('homework_id', $homeworkId)->whereNull('deleted_at')->lockForUpdate()->first();
            if (!$approval) {
                DB::table('homework_approvals')->insert([
                    'homework_id' => $homeworkId, 'status' => 'pending',
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('homework_approvals')->where('homework_id', $homeworkId)->whereNull('deleted_at')->update([
                'status' => $data['decision'],
                'comments' => $data['comments'] ?? null,
                'approved_by' => $userId,
                'approved_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('homeworks')->where('id', $homeworkId)->update([
                'status' => $data['decision'] === 'approved' ? 'publish' : 'draft',
                'updated_by' => $userId,
                'updated_at' => now(),
            ]);
            $this->notifyUser((int) ($homework->teacher_id ?: $homework->created_by), 'Homework '.$data['decision'],
                'Your homework assignment #'.$homeworkId.' has been '.$data['decision'].'.', '/tagore/homework');
            if ($data['decision'] === 'approved') {
                $studentIds = DB::table('student_academics')->where('school_id', $homework->school_id)
                    ->where('academic_year_id', $homework->academic_year_id)->where('standardLink_id', $homework->standardLink_id)
                    ->whereNull('deleted_at')->pluck('user_id')->map(fn ($id) => (int) $id)->unique();
                foreach ($studentIds as $studentId) {
                    $this->notifyUser($studentId, 'New homework published', 'A new assignment is available. Due date: '.$homework->submission_date.'.', '/tagore/homework');
                }
                $parentIds = DB::table('tagore_parent_students')->whereIn('student_id', $studentIds)
                    ->where('status', 'active')->pluck('parent_user_id')->map(fn ($id) => (int) $id)->unique();
                foreach ($parentIds as $parentId) {
                    $this->notifyUser($parentId, 'New homework for your child', 'A new assignment has been published. Due date: '.$homework->submission_date.'.', '/tagore/homework');
                }
            }
        }, 3);

        return back()->with('success', 'Homework approval decision recorded.');
    }

    public function submit(Request $request, int $homeworkId)
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        abort_unless($roles->contains('PARENT') || $roles->contains('STUDENT'), 403);
        $data = $request->validate([
            'student_id' => ['nullable', 'integer'],
            'submission_text' => ['nullable', 'string', 'max:10000'],
            'attachment' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,doc,docx'],
        ]);
        $studentId = $roles->contains('PARENT') ? (int) ($data['student_id'] ?? 0) : $userId;
        if ($roles->contains('PARENT')) {
            abort_unless(DB::table('tagore_parent_students')->where('parent_user_id', $userId)->where('student_id', $studentId)
                ->where('status', 'active')->exists(), 403, 'Parent can submit only for a linked child.');
        } else {
            abort_unless($studentId === $userId, 403);
        }

        $homework = DB::table('homeworks')->where('id', $homeworkId)->where('status', 'publish')->whereNull('deleted_at')->first();
        abort_unless($homework, 404, 'Published homework not found.');
        $enrolment = DB::table('student_academics')->where('school_id', $homework->school_id)
            ->where('academic_year_id', $homework->academic_year_id)->where('standardLink_id', $homework->standardLink_id)
            ->where('user_id', $studentId)->whereNull('deleted_at')->first();
        abort_unless($enrolment, 403, 'Student is not enrolled in the class assigned this homework.');

        abort_if(trim((string) ($data['submission_text'] ?? '')) === '' && !$request->hasFile('attachment'), 422, 'Add a written response or an attachment before submitting.');
        $uploadedFile = $request->file('attachment');

        DB::transaction(function () use ($homework, $studentId, $data, $uploadedFile) {
            $existing = DB::table('student_homework')->where('homework_id', $homework->id)
                ->where('user_id', $studentId)->whereNull('deleted_at')->lockForUpdate()->first();
            if ($existing && $existing->status === 'checked') {
                throw ValidationException::withMessages(['submission' => 'This submission has already been graded. Ask the teacher to reopen it before resubmitting.']);
            }
            $attachments = $existing ? (json_decode((string) $existing->attachment, true) ?: []) : [];
            if ($uploadedFile) $attachments[] = Storage::disk('local')->putFile('homework-submissions', $uploadedFile);
            $values = [
                'attachment' => json_encode(array_values($attachments), JSON_THROW_ON_ERROR),
                'submission_text' => $data['submission_text'] ?? null,
                'submitted_on' => today()->toDateString(),
                'status' => 'unchecked',
                'checked_by' => null,
                'checked_on' => null,
                'marks_obtained' => null,
                'feedback' => null,
                'graded_at' => null,
                'attempt_number' => $existing ? ((int) $existing->attempt_number + 1) : 1,
                'late_submission' => Carbon::parse($homework->submission_date)->lt(today()),
                'updated_at' => now(),
            ];
            if ($existing) {
                DB::table('student_homework')->where('id', $existing->id)->update($values);
            } else {
                DB::table('student_homework')->insert($values + [
                    'homework_id' => $homework->id, 'user_id' => $studentId,
                    'created_at' => now(),
                ]);
            }
            $teacherId = (int) ($homework->teacher_id ?: DB::table('standards_link')->where('id', $homework->standardLink_id)->value('class_teacher_id'));
            if ($teacherId) $this->notifyUser($teacherId, 'Homework submission received', 'A student has submitted homework #'.$homework->id.'.', '/tagore/homework');
        }, 3);

        return back()->with('success', 'Homework submitted. Your submission is awaiting teacher review.');
    }

    public function grade(Request $request, int $submissionId)
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR', 'TEACHER'])->isNotEmpty(), 403);
        $data = $request->validate([
            'marks_obtained' => ['required', 'numeric', 'min:0'],
            'feedback' => ['nullable', 'string', 'max:2000'],
        ]);

        DB::transaction(function () use ($submissionId, $userId, $roles, $data) {
            $submission = DB::table('student_homework as sh')->join('homeworks as h', 'h.id', '=', 'sh.homework_id')
                ->where('sh.id', $submissionId)->whereNull('sh.deleted_at')->lockForUpdate()
                ->first(['sh.*', 'h.school_id', 'h.standardLink_id', 'h.teacher_id', 'h.max_marks']);
            abort_unless($submission, 404);
            $institution = DB::table('tagore_institutions')->where('school_id', $submission->school_id)
                ->where('status', 'active')->whereNull('deleted_at')->first();
            abort_unless($institution, 404);
            $isManager = $roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR'])->isNotEmpty();
            if ($isManager) {
                $this->authorizeInstitution($userId, $roles, (int) $institution->id);
            } else {
                $classTeacherId = (int) DB::table('standards_link')->where('id', $submission->standardLink_id)->value('class_teacher_id');
                abort_unless((int) ($submission->teacher_id ?: $classTeacherId) === $userId, 403);
            }
            abort_if((float) $data['marks_obtained'] > (float) $submission->max_marks, 422, 'Marks cannot exceed the assignment maximum.');
            abort_unless($submission->status === 'unchecked', 409, 'Only unchecked submissions can be graded.');

            $gradingHistory = json_decode((string) ($submission->grading_history ?? '[]'), true) ?: [];
            $gradingHistory[] = [
                'marks_obtained' => (float) $data['marks_obtained'],
                'max_marks' => (float) $submission->max_marks,
                'feedback' => $data['feedback'] ?? null,
                'graded_by' => $userId,
                'graded_at' => now()->toIso8601String(),
            ];
            DB::table('student_homework')->where('id', $submissionId)->update([
                'status' => 'checked',
                'checked_by' => $userId,
                'checked_on' => today()->toDateString(),
                'marks_obtained' => $data['marks_obtained'],
                'feedback' => $data['feedback'] ?? null,
                'comments' => $data['feedback'] ?? null,
                'graded_at' => now(),
                'grading_history' => json_encode($gradingHistory, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
            $this->notifyUser((int) $submission->user_id, 'Homework graded',
                'Your homework has been graded: '.$data['marks_obtained'].' / '.$submission->max_marks.'.', '/tagore/homework');
            $parents = DB::table('tagore_parent_students')->where('student_id', $submission->user_id)
                ->where('status', 'active')->pluck('parent_user_id');
            foreach ($parents as $parentId) {
                $this->notifyUser((int) $parentId, 'Homework graded',
                    'Homework results are available for your child.', '/tagore/homework');
            }
        }, 3);

        return back()->with('success', 'Homework graded and feedback sent to the student / parent.');
    }

    public function reopen(Request $request, int $submissionId)
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR', 'TEACHER'])->isNotEmpty(), 403);
        $data = $request->validate(['reopen_reason' => ['required', 'string', 'max:1000']]);

        DB::transaction(function () use ($submissionId, $userId, $roles, $data) {
            $submission = DB::table('student_homework as sh')->join('homeworks as h', 'h.id', '=', 'sh.homework_id')
                ->where('sh.id', $submissionId)->whereNull('sh.deleted_at')->lockForUpdate()
                ->first(['sh.*', 'h.school_id', 'h.standardLink_id', 'h.teacher_id']);
            abort_unless($submission, 404);
            $institution = DB::table('tagore_institutions')->where('school_id', $submission->school_id)
                ->where('status', 'active')->whereNull('deleted_at')->first();
            abort_unless($institution, 404);
            $isManager = $roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR'])->isNotEmpty();
            if ($isManager) {
                $this->authorizeInstitution($userId, $roles, (int) $institution->id);
            } else {
                $classTeacherId = (int) DB::table('standards_link')->where('id', $submission->standardLink_id)->value('class_teacher_id');
                abort_unless((int) ($submission->teacher_id ?: $classTeacherId) === $userId, 403);
            }
            abort_unless($submission->status === 'checked', 409, 'Only graded submissions can be reopened.');
            DB::table('student_homework')->where('id', $submissionId)->update([
                'status' => 'unchecked',
                'checked_by' => null,
                'checked_on' => null,
                'marks_obtained' => null,
                'feedback' => null,
                'graded_at' => null,
                'reopened_by' => $userId,
                'reopened_at' => now(),
                'reopen_reason' => $data['reopen_reason'],
                'updated_at' => now(),
            ]);
            $this->notifyUser((int) $submission->user_id, 'Homework reopened',
                'Your homework submission has been reopened for another attempt.', '/tagore/homework');
        }, 3);

        return back()->with('success', 'Submission reopened. Previous grades remain in the grading history.');
    }

    public function downloadSubmission(Request $request, int $submissionId, int $attachmentIndex)
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        $submission = DB::table('student_homework as sh')->join('homeworks as h', 'h.id', '=', 'sh.homework_id')
            ->where('sh.id', $submissionId)->whereNull('sh.deleted_at')
            ->first(['sh.*', 'h.school_id', 'h.standardLink_id', 'h.teacher_id']);
        abort_unless($submission, 404);
        $studentAccess = (int) $submission->user_id === $userId
            || ($roles->contains('PARENT') && DB::table('tagore_parent_students')->where('parent_user_id', $userId)
                ->where('student_id', $submission->user_id)->where('status', 'active')->exists());
        if (!$studentAccess) {
            $institution = DB::table('tagore_institutions')->where('school_id', $submission->school_id)->where('status', 'active')->whereNull('deleted_at')->first();
            abort_unless($institution, 404);
            $isManager = $roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR'])->isNotEmpty();
            if ($isManager) $this->authorizeInstitution($userId, $roles, (int) $institution->id);
            else {
                $classTeacherId = (int) DB::table('standards_link')->where('id', $submission->standardLink_id)->value('class_teacher_id');
                abort_unless($roles->contains('TEACHER') && (int) ($submission->teacher_id ?: $classTeacherId) === $userId, 403);
            }
        }
        $attachments = json_decode((string) $submission->attachment, true) ?: [];
        abort_unless(isset($attachments[$attachmentIndex]) && is_string($attachments[$attachmentIndex]) && str_starts_with($attachments[$attachmentIndex], 'homework-submissions/') && Storage::disk('local')->exists($attachments[$attachmentIndex]), 404);
        return Storage::disk('local')->download($attachments[$attachmentIndex]);
    }

    private function notifyUser(int $userId, string $title, string $message, string $url): void
    {
        if (!DB::table('users')->where('id', $userId)->exists()) return;
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => \App\Notifications\NewMessageNotification::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $userId,
            'data' => json_encode(['data' => ['title' => $title, 'message' => $message, 'url' => $url]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function authorizeInstitution(int $userId, $roles, int $institutionId): void
    {
        if ($roles->contains('OWNER') && in_array($institutionId, $this->institutionIds($userId, $roles), true)) return;
        $allowed = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.institution_id', $institutionId)->where('ur.status', 'active')
            ->where('r.status', 'active')->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR', 'TEACHER'])
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();
        abort_unless($allowed, 403);
    }

    private function institutionIds(int $userId, $roles): array
    {
        $globalOwner = $roles->contains('OWNER') && DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->whereNull('ur.institution_id')->where('ur.status', 'active')
            ->where('r.status', 'active')->where('r.code', 'OWNER')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();
        if ($globalOwner) return DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
        return DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR', 'TEACHER'])->whereNotNull('ur.institution_id')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    private function roles(int $userId)
    {
        return DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
    }
}
