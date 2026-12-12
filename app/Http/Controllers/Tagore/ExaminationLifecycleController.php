<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ExaminationLifecycleController extends Controller
{
    private const MANAGERS = ['OWNER', 'PRINCIPAL', 'COORDINATOR', 'IT_ADMIN'];

    public function admitCard(Request $request, int $examId, int $studentId)
    {
        [$roles, $institutionIds] = $this->context($request);
        $exam = $this->exam($examId, $institutionIds);
        abort_unless($exam && $exam->status !== 'withdrawn', 404);

        $isSelf = (int) $request->user()->id === $studentId && $roles->contains('STUDENT');
        $isParent = $roles->contains('PARENT') && DB::table('tagore_parent_students')
            ->where('parent_user_id', $request->user()->id)->where('student_id', $studentId)
            ->where('status', 'active')->exists();
        $isManager = $roles->intersect(self::MANAGERS)->isNotEmpty();
        abort_unless($isManager || in_array($exam->status, ['marks_entry', 'moderated', 'published'], true), 404);
        abort_unless($isSelf || $isParent || ($isManager && in_array((int) $exam->institution_id, $institutionIds, true)), 403);

        $student = DB::table('users as u')
            ->join('student_academics as sa', 'sa.user_id', '=', 'u.id')
            ->where('u.id', $studentId)->where('u.usergroup_id', 6)->where('u.school_id', $exam->school_id)
            ->where('sa.academic_year_id', $exam->academic_year_id)->where('sa.standardLink_id', $exam->standard_link_id)
            ->whereNull('u.deleted_at')->whereNull('sa.deleted_at')
            ->first(['u.id', 'u.name', 'u.school_id', 'sa.roll_number']);
        abort_unless($student, 404, 'Student is not enrolled in this examination class and academic year.');

        $subjects = DB::table('tagore_exam_subjects')->where('exam_id', $examId)
            ->orderBy('exam_date')->orderBy('start_time')->orderBy('subject_name')->get();
        abort_if($subjects->isEmpty(), 409, 'The examination schedule has not been published yet.');

        $isStudent = $isSelf;
        return view('tagore.examinations.admit-card', compact('exam', 'student', 'subjects', 'isStudent'));
    }

    public function availableAdmitCards(Request $request)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->contains('PARENT') || $roles->contains('STUDENT'), 403);
        $studentIds = $this->visibleStudentIds($request, $roles);
        abort_unless($studentIds !== [], 403);
        $isStudent = $roles->contains('STUDENT');
        $exams = DB::table('tagore_exams as e')
            ->join('tagore_institutions as i', 'i.id', '=', 'e.institution_id')
            ->join('student_academics as sa', function ($join) {
                $join->on('sa.academic_year_id', '=', 'e.academic_year_id')
                    ->on('sa.standardLink_id', '=', 'e.standard_link_id');
            })
            ->join('users as u', 'u.id', '=', 'sa.user_id')
            ->whereIn('u.id', $studentIds)->whereIn('e.institution_id', $institutionIds)
            ->where('u.usergroup_id', 6)->whereIn('e.status', ['marks_entry', 'moderated', 'published'])
            ->whereDate('e.end_date', '>=', today())->whereNull('u.deleted_at')->whereNull('sa.deleted_at')
            ->whereExists(function ($query) {
                $query->selectRaw('1')->from('tagore_exam_subjects as es')->whereColumn('es.exam_id', 'e.id');
            })
            ->orderBy('e.start_date')->get([
                'e.id as exam_id', 'e.name as exam_name', 'e.exam_type', 'e.start_date', 'e.end_date',
                'i.display_name as institution_name', 'u.id as student_id', 'u.name as student_name', 'sa.roll_number',
            ]);
        return view('tagore.examinations.available-admit-cards', compact('exams', 'isStudent'));
    }

    public function admitCards(Request $request, int $examId)
    {
        [$roles, $institutionIds] = $this->context($request);
        $exam = $this->exam($examId, $institutionIds);
        abort_unless($exam && $exam->status !== 'withdrawn', 404);
        $manager = $roles->intersect(self::MANAGERS)->isNotEmpty();
        $visibleIds = $this->visibleStudentIds($request, $roles);
        abort_unless($manager || $visibleIds !== [], 403);

        $query = DB::table('student_academics as sa')->join('users as u', 'u.id', '=', 'sa.user_id')
            ->where('u.school_id', $exam->school_id)->where('sa.academic_year_id', $exam->academic_year_id)
            ->where('sa.standardLink_id', $exam->standard_link_id)->where('u.usergroup_id', 6)
            ->whereNull('u.deleted_at')->whereNull('sa.deleted_at');
        if (!$manager) $query->whereIn('u.id', $visibleIds);
        $students = $query->orderBy('sa.roll_number')->orderBy('u.name')
            ->get(['u.id', 'u.name', 'sa.roll_number']);
        return view('tagore.examinations.admit-cards', compact('exam', 'students'));
    }

    public function revaluationIndex(Request $request, int $examId)
    {
        [$roles, $institutionIds] = $this->context($request);
        $exam = $this->exam($examId, $institutionIds);
        abort_unless($exam && $exam->status === 'published', 404);
        $manager = $roles->intersect(self::MANAGERS)->isNotEmpty();
        $canDecide = $roles->intersect(['OWNER', 'PRINCIPAL', 'IT_ADMIN'])->isNotEmpty();
        $studentIds = $this->visibleStudentIds($request, $roles);
        abort_unless($manager || $studentIds !== [], 403);

        $query = DB::table('tagore_exam_revaluation_requests as r')
            ->join('tagore_exam_subjects as es', 'es.id', '=', 'r.exam_subject_id')
            ->join('users as u', 'u.id', '=', 'r.student_id')
            ->where('r.exam_id', $examId)->orderByDesc('r.created_at');
        if (!$manager) $query->whereIn('r.student_id', $studentIds);
        $requests = $query->get(['r.*', 'es.subject_name', 'es.max_marks', 'u.name as student_name']);

        $subjects = DB::table('tagore_exam_subjects as es')
            ->join('tagore_results as r', function ($join) use ($examId) {
                $join->on('r.subject', '=', 'es.subject_name')->where('r.exam_id', '=', $examId);
            })
            ->where('es.exam_id', $examId)->where('r.status', 'published')
            ->whereIn('r.student_id', $studentIds ?: [0])
            ->select('es.id', 'es.subject_name', 'es.max_marks', 'r.student_id', 'r.marks')
            ->orderBy('es.subject_name')->get();

        $students = $manager ? DB::table('student_academics as sa')
            ->join('users as u', 'u.id', '=', 'sa.user_id')
            ->where('u.school_id', $exam->school_id)->where('sa.academic_year_id', $exam->academic_year_id)
            ->where('sa.standardLink_id', $exam->standard_link_id)->where('u.usergroup_id', 6)
            ->whereNull('u.deleted_at')->whereNull('sa.deleted_at')->orderBy('sa.roll_number')->get(['u.id', 'u.name', 'sa.roll_number'])
            : DB::table('users')->whereIn('id', $studentIds)->where('school_id', $exam->school_id)->where('usergroup_id', 6)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name']);

        return view('tagore.examinations.revaluation', compact('exam', 'requests', 'subjects', 'students', 'manager', 'canDecide'));
    }

    public function requestRevaluation(Request $request, int $examId)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->contains('STUDENT') || $roles->contains('PARENT'), 403);
        $exam = $this->exam($examId, $institutionIds);
        abort_unless($exam && $exam->status === 'published', 404);
        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'exam_subject_id' => ['required', 'integer'],
            'request_reason' => ['required', 'string', 'min:15', 'max:2000'],
        ]);
        $studentIds = $this->visibleStudentIds($request, $roles);
        abort_unless(in_array((int) $data['student_id'], $studentIds, true), 403);
        $subject = DB::table('tagore_exam_subjects')->where('id', $data['exam_subject_id'])
            ->where('exam_id', $examId)->first();
        abort_unless($subject, 404);
        $result = DB::table('tagore_results')->where('exam_id', $examId)
            ->where('student_id', $data['student_id'])->where('subject', $subject->subject_name)
            ->where('status', 'published')->first();
        abort_unless($result, 404, 'Published subject result was not found.');

        try {
            DB::transaction(function () use ($data, $exam, $subject, $request) {
                DB::table('tagore_exam_revaluation_requests')->insert([
                    'institution_id' => $exam->institution_id, 'exam_id' => $exam->id,
                    'exam_subject_id' => $subject->id, 'student_id' => $data['student_id'],
                    'requested_by' => $request->user()->id, 'request_reason' => trim($data['request_reason']),
                    'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
                ]);
                DB::table('tagore_exam_events')->insert([
                    'exam_id' => $exam->id, 'user_id' => $request->user()->id,
                    'event' => 'revaluation_requested', 'from_status' => 'published', 'to_status' => 'revaluation_pending',
                    'details_json' => json_encode(['student_id' => (int) $data['student_id'], 'subject_id' => (int) $subject->id]),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
            });
        } catch (\Illuminate\Database\QueryException $exception) {
            if (str_contains(strtolower($exception->getMessage()), 'unique')) {
                throw ValidationException::withMessages(['exam_subject_id' => 'A revaluation request already exists for this student and subject.']);
            }
            throw $exception;
        }

        return back()->with('success', 'Revaluation request submitted for independent review.');
    }

    public function decideRevaluation(Request $request, int $requestId)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'IT_ADMIN'])->isNotEmpty(), 403);
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'revised_marks' => ['nullable', 'numeric', 'min:0'],
            'decision_note' => ['required', 'string', 'min:5', 'max:2000'],
        ]);
        DB::transaction(function () use ($requestId, $request, $institutionIds, $data) {
            $revaluation = DB::table('tagore_exam_revaluation_requests as r')
                ->join('tagore_exam_subjects as es', 'es.id', '=', 'r.exam_subject_id')
                ->join('tagore_exams as e', 'e.id', '=', 'r.exam_id')
                ->where('r.id', $requestId)->whereIn('r.institution_id', $institutionIds)
                ->lockForUpdate()->first(['r.*', 'es.subject_name', 'es.max_marks', 'es.pass_marks', 'e.name as exam_name']);
            abort_unless($revaluation, 404);
            abort_unless($revaluation->status === 'pending', 409, 'This request has already been decided.');
            if ($data['decision'] === 'approved') {
                if (!array_key_exists('revised_marks', $data) || $data['revised_marks'] === null) {
                    throw ValidationException::withMessages(['revised_marks' => 'Enter the independently verified final marks.']);
                }
                abort_if((float) $data['revised_marks'] > (float) $revaluation->max_marks, 422, 'Revised marks cannot exceed the subject maximum.');
                $mark = DB::table('tagore_exam_marks as m')->join('tagore_exam_subjects as es', 'es.id', '=', 'm.exam_subject_id')
                    ->where('m.exam_subject_id', $revaluation->exam_subject_id)->where('m.student_id', $revaluation->student_id)
                    ->first(['m.*', 'es.exam_id']);
                abort_unless($mark, 404, 'Original examination mark was not found.');
                $old = ['marks_obtained' => $mark->marks_obtained, 'is_absent' => (bool) $mark->is_absent, 'remarks' => $mark->remarks];
                DB::table('tagore_exam_marks')->where('id', $mark->id)->update([
                    'marks_obtained' => $data['revised_marks'], 'is_absent' => false,
                    'remarks' => 'Revaluation approved: '.$data['decision_note'],
                    'updated_at' => now(),
                ]);
                DB::table('tagore_exam_mark_events')->insert([
                    'exam_mark_id' => $mark->id, 'student_id' => $revaluation->student_id,
                    'changed_by' => $request->user()->id, 'old_values_json' => json_encode($old),
                    'new_values_json' => json_encode(['marks_obtained' => $data['revised_marks'], 'is_absent' => false, 'remarks' => 'Revaluation approved']),
                    'created_at' => now(), 'updated_at' => now(),
                ]);
                $percentage = (float) $revaluation->max_marks > 0 ? ((float) $data['revised_marks'] / (float) $revaluation->max_marks) * 100 : 0;
                $grade = DB::table('tagore_exam_grade_scales')->where('exam_id', $revaluation->exam_id)
                    ->where('min_percentage', '<=', $percentage)->where(function ($q) use ($percentage) {
                        $q->where('max_percentage', '>', $percentage);
                        if ($percentage >= 100) $q->orWhere('max_percentage', 100);
                    })->orderByDesc('min_percentage')->value('grade') ?? ((float) $data['revised_marks'] >= 0 ? 'PASS' : 'FAIL');
                DB::table('tagore_results')->where('exam_id', $revaluation->exam_id)
                    ->where('student_id', $revaluation->student_id)->where('subject', $revaluation->subject_name)
                    ->where('status', 'published')->update([
                        'marks' => $data['revised_marks'], 'grade' => $grade === 'PASS' || $grade === 'FAIL' ? ((float) $data['revised_marks'] >= (float) $revaluation->pass_marks ? 'PASS' : 'FAIL') : $grade,
                        'grade_remark' => $data['decision_note'], 'published_at' => now(), 'updated_at' => now(),
                    ]);
            }
            DB::table('tagore_exam_revaluation_requests')->where('id', $requestId)->update([
                'status' => $data['decision'], 'revised_marks' => $data['decision'] === 'approved' ? $data['revised_marks'] : null,
                'decision_note' => trim($data['decision_note']), 'decided_by' => $request->user()->id,
                'decided_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('tagore_exam_events')->insert([
                'exam_id' => $revaluation->exam_id, 'user_id' => $request->user()->id,
                'event' => 'revaluation_'.$data['decision'], 'from_status' => 'revaluation_pending', 'to_status' => $data['decision'],
                'details_json' => json_encode(['request_id' => $requestId, 'student_id' => $revaluation->student_id, 'revised_marks' => $data['revised_marks'] ?? null]),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);

        return back()->with('success', 'Revaluation decision recorded with an audit trail.');
    }

    private function exam(int $examId, array $institutionIds): ?object
    {
        return DB::table('tagore_exams as e')->join('tagore_institutions as i', 'i.id', '=', 'e.institution_id')
            ->where('e.id', $examId)->whereIn('e.institution_id', $institutionIds)
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->first(['e.*', 'i.school_id', 'i.display_name as institution_name']);
    }

    private function visibleStudentIds(Request $request, $roles): array
    {
        if ($roles->contains('STUDENT')) return [(int) $request->user()->id];
        if ($roles->contains('PARENT')) {
            return DB::table('tagore_parent_students')->where('parent_user_id', $request->user()->id)
                ->where('status', 'active')->pluck('student_id')->map(fn ($id) => (int) $id)->all();
        }
        return [];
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
                ->whereNotNull('institution_id')->pluck('institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
            $studentIds = $this->visibleStudentIds($request, $roles);
            if ($studentIds !== []) {
                $schoolIds = DB::table('users')->whereIn('id', $studentIds)->pluck('school_id')->unique();
                $ids = array_values(array_unique(array_merge($ids, DB::table('tagore_institutions')
                    ->whereIn('school_id', $schoolIds)->where('status', 'active')->whereNull('deleted_at')
                    ->pluck('id')->map(fn ($id) => (int) $id)->all())));
            }
        }
        return [$roles, $ids];
    }
}
