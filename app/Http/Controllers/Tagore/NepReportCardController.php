<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class NepReportCardController extends Controller
{
    private const MANAGERS = ['OWNER', 'PRINCIPAL', 'COORDINATOR', 'IT_ADMIN'];

    public function index(Request $request)
    {
        [$roles, $institutionIds] = $this->context($request);
        $manager = $roles->intersect(self::MANAGERS)->isNotEmpty();
        abort_unless($manager || $roles->contains('TEACHER'), 403);

        $templates = DB::table('tagore_report_card_templates as t')
            ->join('tagore_institutions as i', 'i.id', '=', 't.institution_id')
            ->join('academic_years as y', 'y.id', '=', 't.academic_year_id')
            ->whereIn('t.institution_id', $institutionIds)->orderByDesc('y.id')
            ->get(['t.*', 'i.display_name as institution_name', 'y.name as academic_year_label']);

        $assessmentsQuery = DB::table('tagore_student_competency_assessments as a')
            ->join('tagore_institutions as i', 'i.id', '=', 'a.institution_id')
            ->join('users as s', 's.id', '=', 'a.student_id')
            ->join('users as teacher', 'teacher.id', '=', 'a.assessed_by')
            ->whereIn('a.institution_id', $institutionIds)->orderByDesc('a.updated_at');
        if (!$manager) {
            $assignments = DB::table('class_teacher_links')->where('teacher_id', $request->user()->id)
                ->where('status', 1)->whereNull('deleted_at')->get(['standardLink_id', 'academic_year_id']);
            if ($assignments->isEmpty()) $assessmentsQuery->whereRaw('1 = 0');
            else $assessmentsQuery->where(function ($q) use ($assignments) {
                foreach ($assignments as $assignment) {
                    $q->orWhere(fn ($inner) => $inner->where('a.standard_link_id', $assignment->standardLink_id)
                        ->where('a.academic_year_id', $assignment->academic_year_id));
                }
            });
        }
        $assessments = $assessmentsQuery->limit(300)
            ->get(['a.*', 'i.display_name as institution_name', 's.name as student_name', 'teacher.name as teacher_name']);

        $institutions = DB::table('tagore_institutions')->whereIn('id', $institutionIds)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('display_name')
            ->get(['id', 'display_name', 'school_id']);
        $schoolIds = $institutions->pluck('school_id')->unique()->all();
        $years = DB::table('academic_years as y')->join('schools as s', 's.id', '=', 'y.school_id')
            ->whereIn('y.school_id', $schoolIds)->orderByDesc('y.id')->get(['y.id', 'y.name', 'y.school_id']);

        $studentQuery = DB::table('student_academics as sa')->join('users as u', 'u.id', '=', 'sa.user_id')
            ->join('schools as s', 's.id', '=', 'u.school_id')
            ->whereIn('u.school_id', $schoolIds)->where('u.usergroup_id', 6)->where('u.status', 'active')
            ->whereNull('u.deleted_at')->whereNull('sa.deleted_at');
        if (!$manager) {
            $assignments = DB::table('class_teacher_links')->where('teacher_id', $request->user()->id)
                ->where('status', 1)->whereNull('deleted_at')->get(['standardLink_id', 'academic_year_id']);
            if ($assignments->isEmpty()) $studentQuery->whereRaw('1 = 0');
            else $studentQuery->where(function ($q) use ($assignments) {
                foreach ($assignments as $assignment) {
                    $q->orWhere(fn ($inner) => $inner->where('sa.standardLink_id', $assignment->standardLink_id)
                        ->where('sa.academic_year_id', $assignment->academic_year_id));
                }
            });
        }
        $students = $studentQuery->distinct()->orderBy('u.name')->limit(1200)
            ->get(['u.id', 'u.name', 'u.school_id', 'sa.academic_year_id', 'sa.standardLink_id']);

        return view('tagore.report-cards.index', compact('roles', 'manager', 'templates', 'assessments', 'institutions', 'years', 'students'));
    }

    public function saveTemplate(Request $request)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(self::MANAGERS)->isNotEmpty(), 403);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'academic_year_id' => ['required', 'integer'],
            'name' => ['required', 'string', 'max:160'],
            'domains_text' => ['required', 'string', 'max:2000'],
            'show_subject_marks' => ['nullable', 'boolean'],
            'show_teacher_comments' => ['nullable', 'boolean'],
        ]);
        abort_unless(in_array((int) $data['institution_id'], $institutionIds, true), 403);
        $institution = DB::table('tagore_institutions')->where('id', $data['institution_id'])
            ->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($institution, 404);
        abort_unless(DB::table('academic_years')->where('id', $data['academic_year_id'])
            ->where('school_id', $institution->school_id)->exists(), 422, 'Academic year does not belong to this institution.');

        $domains = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $data['domains_text'])))));
        if ($domains === []) throw ValidationException::withMessages(['domains' => 'At least one competency domain is required.']);

        DB::transaction(function () use ($data, $domains, $request) {
            $existing = DB::table('tagore_report_card_templates')->where('institution_id', $data['institution_id'])
                ->where('academic_year_id', $data['academic_year_id'])->first();
            $values = [
                'name' => trim($data['name']), 'domains_json' => json_encode($domains),
                'show_subject_marks' => (bool) ($data['show_subject_marks'] ?? false),
                'show_teacher_comments' => (bool) ($data['show_teacher_comments'] ?? false),
                'status' => 'active', 'approved_by' => $request->user()->id,
                'approved_at' => now(), 'updated_at' => now(),
            ];
            if ($existing) {
                DB::table('tagore_report_card_templates')->where('id', $existing->id)->update($values);
                $templateId = (int) $existing->id;
            } else {
                $templateId = DB::table('tagore_report_card_templates')->insertGetId($values + [
                    'institution_id' => $data['institution_id'], 'academic_year_id' => $data['academic_year_id'],
                    'created_by' => $request->user()->id, 'created_at' => now(),
                ]);
            }
        });
        return back()->with('success', 'NEP-HPC report-card template saved and approved.');
    }

    public function storeAssessment(Request $request)
    {
        [$roles, $institutionIds] = $this->context($request);
        $manager = $roles->intersect(self::MANAGERS)->isNotEmpty();
        abort_unless($manager || $roles->contains('TEACHER'), 403);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'academic_year_id' => ['required', 'integer'],
            'standard_link_id' => ['required', 'integer'],
            'student_id' => ['required', 'integer'],
            'domain' => ['required', 'string', 'max:100'],
            'competency' => ['required', 'string', 'max:190'],
            'rating' => ['required', 'integer', 'min:1', 'max:5'],
            'teacher_comment' => ['nullable', 'string', 'max:2000'],
        ]);
        abort_unless(in_array((int) $data['institution_id'], $institutionIds, true), 403);
        $institution = DB::table('tagore_institutions')->where('id', $data['institution_id'])
            ->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($institution, 404);
        $template = DB::table('tagore_report_card_templates')->where('institution_id', $institution->id)
            ->where('academic_year_id', $data['academic_year_id'])->where('status', 'active')->first();
        abort_unless($template, 409, 'An approved report-card template is required before competency assessment.');
        $domains = json_decode($template->domains_json, true) ?: [];
        abort_unless(in_array(trim($data['domain']), $domains, true), 422, 'Competency domain is not part of the approved report-card template.');

        $enrollment = DB::table('student_academics as sa')->join('users as u', 'u.id', '=', 'sa.user_id')
            ->where('u.id', $data['student_id'])->where('u.school_id', $institution->school_id)
            ->where('u.usergroup_id', 6)->where('sa.academic_year_id', $data['academic_year_id'])
            ->where('sa.standardLink_id', $data['standard_link_id'])->whereNull('u.deleted_at')->whereNull('sa.deleted_at')
            ->first(['u.id']);
        abort_unless($enrollment, 404, 'Student is not enrolled in this class and academic year.');

        if (!$manager) {
            abort_unless(DB::table('class_teacher_links')->where('teacher_id', $request->user()->id)
                ->where('standardLink_id', $data['standard_link_id'])->where('academic_year_id', $data['academic_year_id'])
                ->where('status', 1)->whereNull('deleted_at')->exists(), 403, 'You are not assigned to this class and academic year.');
        }

        DB::transaction(function () use ($data, $request, $institution) {
            $existing = DB::table('tagore_student_competency_assessments')
                ->where('student_id', $data['student_id'])->where('academic_year_id', $data['academic_year_id'])
                ->where('domain', trim($data['domain']))->where('competency', trim($data['competency']))
                ->lockForUpdate()->first();
            abort_if($existing && $existing->status === 'approved', 409, 'Approved competency assessments are locked.');
            $values = [
                'institution_id' => $institution->id, 'standard_link_id' => $data['standard_link_id'],
                'rating' => $data['rating'], 'teacher_comment' => $data['teacher_comment'] ?? null,
                'status' => 'submitted', 'assessed_by' => $request->user()->id,
                'approved_by' => null, 'approved_at' => null, 'updated_at' => now(),
            ];
            if ($existing) {
                DB::table('tagore_student_competency_assessments')->where('id', $existing->id)->update($values);
                $assessmentId = (int) $existing->id;
                $from = $existing->status;
            } else {
                $assessmentId = DB::table('tagore_student_competency_assessments')->insertGetId($values + [
                    'academic_year_id' => $data['academic_year_id'], 'student_id' => $data['student_id'],
                    'domain' => trim($data['domain']), 'competency' => trim($data['competency']),
                    'created_at' => now(),
                ]);
                $from = null;
            }
            DB::table('tagore_student_competency_events')->insert([
                'assessment_id' => $assessmentId, 'actor_user_id' => $request->user()->id,
                'event_type' => 'submitted', 'from_status' => $from, 'to_status' => 'submitted',
                'details_json' => json_encode(['rating' => (int) $data['rating']]), 'created_at' => now(),
            ]);
        }, 3);
        return back()->with('success', 'Competency assessment submitted for independent review.');
    }

    public function approveAssessment(Request $request, int $assessmentId)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(self::MANAGERS)->isNotEmpty(), 403);
        DB::transaction(function () use ($assessmentId, $institutionIds, $request) {
            $assessment = DB::table('tagore_student_competency_assessments')->where('id', $assessmentId)
                ->whereIn('institution_id', $institutionIds)->lockForUpdate()->first();
            abort_unless($assessment, 404);
            abort_unless($assessment->status === 'submitted', 409, 'Only submitted competency assessments can be approved.');
            DB::table('tagore_student_competency_assessments')->where('id', $assessmentId)->update([
                'status' => 'approved', 'approved_by' => $request->user()->id,
                'approved_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('tagore_student_competency_events')->insert([
                'assessment_id' => $assessmentId, 'actor_user_id' => $request->user()->id,
                'event_type' => 'approved', 'from_status' => 'submitted', 'to_status' => 'approved',
                'details_json' => json_encode(['rating' => (int) $assessment->rating]), 'created_at' => now(),
            ]);
        }, 3);
        return back()->with('success', 'Competency assessment approved for report-card publication.');
    }

    public function studentReportCard(Request $request, int $studentId, int $academicYearId)
    {
        [$roles, $institutionIds] = $this->context($request);
        $isSelf = (int) $request->user()->id === $studentId && $roles->contains('STUDENT');
        $isParent = $roles->contains('PARENT') && DB::table('tagore_parent_students')
            ->where('parent_user_id', $request->user()->id)->where('student_id', $studentId)->where('status', 'active')->exists();
        $student = DB::table('users')->where('id', $studentId)->where('usergroup_id', 6)->whereNull('deleted_at')->first(['id', 'name', 'school_id']);
        abort_unless($student, 404);
        $institution = DB::table('tagore_institutions')->whereIn('id', $institutionIds)->where('school_id', $student->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->first();
        $isManager = $roles->intersect(self::MANAGERS)->isNotEmpty();
        abort_unless($isSelf || $isParent || ($isManager && $institution), 403);
        abort_unless($institution, 404);
        $enrollment = DB::table('student_academics')->where('user_id', $studentId)
            ->where('academic_year_id', $academicYearId)->whereNull('deleted_at')->first();
        abort_unless($enrollment, 404);
        $template = DB::table('tagore_report_card_templates')->where('institution_id', $institution->id)
            ->where('academic_year_id', $academicYearId)->where('status', 'active')->first();
        abort_unless($template && $template->approved_by, 404, 'An approved holistic report-card template is not available.');
        $results = DB::table('tagore_results')->where('student_id', $studentId)
            ->where('institution_id', $institution->id)->where('academic_year_id', $academicYearId)
            ->where('status', 'published')->orderBy('exam_name')->orderBy('subject')->get();
        $competencies = DB::table('tagore_student_competency_assessments')->where('student_id', $studentId)
            ->where('institution_id', $institution->id)->where('academic_year_id', $academicYearId)
            ->where('status', 'approved')->orderBy('domain')->orderBy('competency')->get();
        return view('tagore.report-cards.student', compact('student', 'institution', 'template', 'results', 'competencies', 'academicYearId'));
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
                ->whereNotNull('institution_id')
                ->where(fn ($q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', today()))
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
                ->pluck('institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
            $studentIds = [];
            if ($roles->contains('STUDENT')) $studentIds[] = (int) $request->user()->id;
            if ($roles->contains('PARENT')) {
                $studentIds = DB::table('tagore_parent_students')->where('parent_user_id', $request->user()->id)
                    ->where('status', 'active')->pluck('student_id')->map(fn ($id) => (int) $id)->all();
            }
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
