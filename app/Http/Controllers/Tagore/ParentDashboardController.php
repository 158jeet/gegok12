<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use App\Services\Tagore\LiveFeedService;

class ParentDashboardController extends Controller
{
    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        abort_unless($this->roles($userId)->contains('PARENT'), 403);

        $children = DB::table('tagore_parent_students as ps')
            ->join('users as u', 'u.id', '=', 'ps.student_id')
            ->where('ps.parent_user_id', $userId)
            ->where('ps.status', 'active')
            ->where('u.status', 'active')
            ->whereNull('u.deleted_at')
            ->orderBy('u.name')
            ->get([
                'ps.student_id',
                'ps.relationship',
                'u.name',
                'u.school_id',
            ])
            ->map(function ($child) {
                $child->institution = DB::table('tagore_institutions')
                    ->where('school_id', $child->school_id)
                    ->where('status', 'active')
                    ->whereNull('deleted_at')
                    ->orderBy('id')
                    ->value('display_name');

                return $child;
            });

        $studentIds = $children->pluck('student_id');

        $hostelResidents = DB::table('tagore_hostel_allocations as a')
            ->join('tagore_hostel_rooms as r', 'r.id', '=', 'a.room_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'r.institution_id')
            ->whereIn('a.student_id', $studentIds)
            ->where('a.status', 'active')
            ->where('r.status', 'active')
            ->where('i.status', 'active')
            ->whereNull('i.deleted_at')
            ->get(['a.student_id', 'a.bed_no', 'a.check_in', 'r.hostel_name', 'r.room_no', 'i.display_name as institution'])
            ->keyBy('student_id');

        $hostelRollCalls = DB::table('tagore_hostel_roll_calls')
            ->whereIn('student_id', $studentIds)
            ->whereDate('attendance_date', today())
            ->orderBy('session')
            ->get(['student_id', 'session', 'status', 'attendance_date', 'remarks'])
            ->groupBy('student_id');

        $hostelOutpasses = DB::table('tagore_hostel_outpasses')
            ->whereIn('student_id', $studentIds)
            ->whereIn('status', ['pending', 'approved', 'checked_out'])
            ->where(function ($query) { $query->whereNull('expected_return_at')->orWhere('expected_return_at', '>=', now()->subDay()); })
            ->orderByDesc('departure_at')
            ->limit(50)
            ->get(['student_id', 'purpose', 'departure_at', 'expected_return_at', 'status'])
            ->groupBy('student_id');

        $feeSummary = DB::table('tagore_fee_obligations as o')
            ->join('tagore_institutions as i', 'i.id', '=', 'o.institution_id')
            ->whereIn('o.student_id', $studentIds)
            ->whereIn('o.status', ['pending', 'partial', 'overdue', 'paid'])
            ->where('i.status', 'active')
            ->whereNull('i.deleted_at')
            ->selectRaw('o.student_id, COALESCE(SUM(o.net_amount),0) payable, COALESCE(SUM(o.paid_amount),0) paid, COALESCE(SUM(o.outstanding_amount),0) outstanding')
            ->groupBy('o.student_id')
            ->get()
            ->keyBy('student_id');

        $feeObligations = DB::table('tagore_fee_obligations as o')
            ->join('users as u', 'u.id', '=', 'o.student_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'o.institution_id')
            ->whereIn('o.student_id', $studentIds)
            ->where('u.status', 'active')
            ->whereNull('u.deleted_at')
            ->where('i.status', 'active')
            ->whereNull('i.deleted_at')
            ->where('o.outstanding_amount', '>', 0)
            ->whereIn('o.status', ['pending', 'partial', 'overdue'])
            ->orderBy('o.due_date')
            ->orderBy('o.id')
            ->get([
                'o.id as fee_obligation_id',
                'o.student_id',
                'u.name as student_name',
                'o.institution_id',
                'i.display_name as institution',
                'o.due_date',
                'o.outstanding_amount',
                'o.status',
            ]);

        $reservedAmounts = collect();
        if ($feeObligations->isNotEmpty()) {
            $reservedAmounts = DB::table('tagore_payment_order_allocations as a')
                ->join('tagore_payment_orders as p', 'p.id', '=', 'a.payment_order_id')
                ->whereIn('p.status', ['created', 'payment_initiated', 'review_required'])
                ->where(function ($query) { $query->where('p.status', 'review_required')->orWhere('p.expires_at', '>', now()); })
                ->whereIn('a.fee_obligation_id', $feeObligations->pluck('fee_obligation_id'))
                ->groupBy('a.fee_obligation_id')
                ->select('a.fee_obligation_id', DB::raw('SUM(a.amount) as reserved_amount'))
                ->pluck('reserved_amount', 'a.fee_obligation_id');
        }

        $feeObligations->transform(function ($obligation) use ($reservedAmounts) {
            $obligation->reserved_amount = round((float) ($reservedAmounts[$obligation->fee_obligation_id] ?? 0), 2);
            $obligation->available_amount = max(0, round((float) $obligation->outstanding_amount - $obligation->reserved_amount, 2));

            return $obligation;
        });

        $attendanceSummary = DB::table('attendances')
            ->whereIn('user_id', $studentIds)
            ->selectRaw('user_id, COUNT(*) total, SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) present')
            ->groupBy('user_id')
            ->get()
            ->keyBy('user_id');

        $results = DB::table('tagore_results')
            ->whereIn('student_id', $studentIds)
            ->where('status', 'published')
            ->orderByDesc('id')
            ->get(['student_id', 'exam_name', 'subject', 'marks', 'max_marks', 'grade']);

        $latestResults = $results->groupBy('student_id')->map(function ($rows) {
            $exam = $rows->first()->exam_name;
            $examRows = $rows->where('exam_name', $exam);
            $max = (float) $examRows->sum('max_marks');
            $marks = (float) $examRows->sum('marks');

            return (object) [
                'exam_name' => $exam,
                'percentage' => $max > 0 ? round(($marks / $max) * 100, 1) : null,
                'subjects' => $examRows->count(),
            ];
        });

        $familySummary = (object) [
            'children_count' => $children->count(),
            'payable' => round((float) $feeSummary->sum('payable'), 2),
            'paid' => round((float) $feeSummary->sum('paid'), 2),
            'outstanding' => round((float) $feeSummary->sum('outstanding'), 2),
            'children_with_due' => $children->filter(function ($child) use ($feeSummary) {
                return (float) ($feeSummary->get($child->student_id)->outstanding ?? 0) > 0.009;
            })->count(),
        ];

        $cards = $children->map(function ($child) use ($feeSummary, $attendanceSummary, $latestResults) {
            $fees = $feeSummary->get($child->student_id);
            $attendance = $attendanceSummary->get($child->student_id);

            return (object) [
                'student_id' => $child->student_id,
                'name' => $child->name,
                'institution' => $child->institution,
                'relationship' => $child->relationship,
                'payable' => (float) ($fees->payable ?? 0),
                'paid' => (float) ($fees->paid ?? 0),
                'outstanding' => (float) ($fees->outstanding ?? 0),
                'attendance' => $attendance && (int) $attendance->total > 0
                    ? round(((int) $attendance->present / (int) $attendance->total) * 100, 1)
                    : null,
                'present' => (int) ($attendance->present ?? 0),
                'attendance_total' => (int) ($attendance->total ?? 0),
                'latest_result' => $latestResults->get($child->student_id),
            ];
        });

        $studentAcademicScopes = DB::table('student_academics as sa')
            ->join('academic_years as ay', 'ay.id', '=', 'sa.academic_year_id')
            ->whereIn('sa.user_id', $studentIds)->whereIn('sa.school_id', $children->pluck('school_id'))
            ->where('ay.status', 1)->whereNull('ay.deleted_at')->whereNull('sa.deleted_at')
            ->get(['sa.standardLink_id', 'sa.academic_year_id']);
        $studentStandardIds = $studentAcademicScopes->pluck('standardLink_id')->filter()->unique()->values();
        $studentAcademicYearIds = $studentAcademicScopes->pluck('academic_year_id')->filter()->unique()->values();
        $feedInstitutionIds = DB::table('tagore_institutions')->whereIn('school_id', $children->pluck('school_id'))->where('status', 'active')->whereNull('deleted_at')->pluck('id');
        $liveFeed = LiveFeedService::forSchools($children->pluck('school_id'), $studentStandardIds, true, 10, route('tagore.parent.dashboard'), $studentAcademicYearIds, false, $feedInstitutionIds);

        return view('tagore.parent-dashboard', compact('liveFeed', 'cards', 'familySummary', 'feeObligations', 'hostelResidents', 'hostelRollCalls', 'hostelOutpasses'));
    }

    public function onlineExams(Request $request): View
    {
        $userId = (int) $request->user()->id;
        abort_unless($this->roles($userId)->contains('PARENT'), 403);

        $children = DB::table('tagore_parent_students as ps')
            ->join('users as u', 'u.id', '=', 'ps.student_id')
            ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')
            ->where('u.status', 'active')->whereNull('u.deleted_at')
            ->orderBy('u.name')
            ->get(['ps.student_id', 'u.name', 'u.school_id']);

        $studentIds = $children->pluck('student_id');
        $institutionIds = DB::table('tagore_institutions')
            ->whereIn('school_id', $children->pluck('school_id')->unique())
            ->where('status', 'active')->whereNull('deleted_at')
            ->pluck('id');

        // Parents receive a read-only progress view. Never expose question payloads,
        // answer keys, candidate tokens or in-progress player endpoints.
        $attempts = DB::table('tagore_cbt_attempts as a')
            ->join('tagore_cbt_exams as e', 'e.id', '=', 'a.exam_id')
            ->join('users as u', 'u.id', '=', 'a.student_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'e.institution_id')
            ->whereIn('a.student_id', $studentIds)
            ->whereIn('e.institution_id', $institutionIds)
            ->where('u.status', 'active')->whereNull('u.deleted_at')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->orderByDesc('a.updated_at')->limit(100)
            ->get([
                'a.id', 'a.student_id', 'u.name as student_name',
                'e.title as exam_title', 'e.exam_track', 'a.attempt_no',
                'a.status', 'a.started_at', 'a.submitted_at', 'a.score',
                'a.max_score', 'a.accuracy', 'a.correct_count',
                'a.wrong_count', 'a.unanswered_count', 'i.display_name as institution',
            ]);

        return view('tagore.parent-online-exams', compact('children', 'attempts'));
    }

    public function timetable(Request $request): View
    {
        $userId = (int) $request->user()->id;
        abort_unless($this->roles($userId)->contains('PARENT'), 403);
        $children = DB::table('tagore_parent_students as ps')
            ->join('users as u', 'u.id', '=', 'ps.student_id')
            ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')
            ->where('u.status', 'active')->whereNull('u.deleted_at')->orderBy('u.name')
            ->get(['ps.student_id', 'u.name', 'u.school_id']);
        $children->transform(function ($child) {
            $academic = DB::table('student_academics as sa')
                ->join('academic_years as ay', 'ay.id', '=', 'sa.academic_year_id')
                ->join('tagore_institutions as i', 'i.school_id', '=', 'sa.school_id')
                ->join('standards_link as sl', 'sl.id', '=', 'sa.standardLink_id')
                ->join('standards as st', 'st.id', '=', 'sl.standard_id')
                ->join('sections as sec', 'sec.id', '=', 'sl.section_id')
                ->where('sa.user_id', $child->student_id)->where('sa.school_id', $child->school_id)
                ->where('ay.status', 1)->whereNull('ay.deleted_at')
                ->where('i.status', 'active')->whereNull('i.deleted_at')
                ->where('sl.status', 1)->whereNull('sl.deleted_at')
                ->orderByDesc('sa.id')
                ->first(['sa.academic_year_id', 'sa.standardLink_id as standard_link_id', 'i.id as institution_id', 'i.display_name as institution', 'ay.name as academic_year', 'st.id as standard_id', 'st.name as class_name', 'sec.id as section_id', 'sec.name as section_name']);
            $child->academic = $academic;
            $child->days = collect();
            if (!$academic) return $child;
            $slots = DB::table('tagore_timetable_slots as t')
                ->join('users as teacher', 'teacher.id', '=', 't.teacher_id')
                ->leftJoin('subjects as sub', function ($join) use ($child, $academic) {
                    $join->on('sub.id', '=', 't.subject_id')->where('sub.school_id', $child->school_id)
                        ->where('sub.academic_year_id', $academic->academic_year_id)->where('sub.standard_id', $academic->standard_id)
                        ->where('sub.section_id', $academic->section_id)->where('sub.status', 1)->whereNull('sub.deleted_at');
                })
                ->leftJoin('tagore_timetable_substitutions as ts', function ($join) {
                    $join->on('ts.slot_id', '=', 't.id')->whereColumn('ts.institution_id', 't.institution_id')->where('ts.substitution_date', today()->toDateString())->where('ts.status', 'approved');
                })
                ->leftJoin('users as substitute', 'substitute.id', '=', 'ts.substitute_teacher_id')
                ->where('t.institution_id', $academic->institution_id)->where('t.academic_year_id', $academic->academic_year_id)
                ->where('t.standard_link_id', $academic->standard_link_id)->where('t.status', 'active')
                ->orderBy('t.day_of_week')->orderBy('t.period_no')
                ->get(['t.id', 't.day_of_week', 't.period_no', 't.starts_at', 't.ends_at', 't.room', 'sub.name as subject_name', 'sub.code as subject_code', 'teacher.name as teacher_name', 'substitute.name as substitute_teacher_name']);
            $child->days = $slots->groupBy('day_of_week');
            return $child;
        });
        return view('tagore.parent-timetable', compact('children'));
    }

    public function calendar(Request $request): View
    {
        $userId = (int) $request->user()->id;
        abort_unless($this->roles($userId)->contains('PARENT'), 403);

        // Resolve only active academic scopes for this parent's currently linked children.
        $scopes = DB::table('tagore_parent_students as ps')
            ->join('users as child', 'child.id', '=', 'ps.student_id')
            ->leftJoin('student_academics as sa', function ($join) {
                $join->on('sa.user_id', '=', 'child.id')->on('sa.school_id', '=', 'child.school_id')
                    ->whereNull('sa.deleted_at');
            })
            ->leftJoin('academic_years as ay', function ($join) {
                $join->on('ay.id', '=', 'sa.academic_year_id')->where('ay.status', 1)->whereNull('ay.deleted_at');
            })
            ->join('tagore_institutions as i', 'i.school_id', '=', 'child.school_id')
            ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')
            ->where('child.status', 'active')->whereNull('child.deleted_at')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->select('child.id as student_id', 'child.name as student_name', 'child.school_id',
                'sa.academic_year_id', 'sa.standardLink_id as standard_id', 'i.display_name as institution')
            ->distinct()->get();

        $events = $scopes->isEmpty() ? collect() : DB::table('events as e')
            ->where('e.status', 'active')->whereNull('e.deleted_at')
            ->where(function ($query) use ($scopes) {
                foreach ($scopes as $scope) {
                    $query->orWhere(function ($match) use ($scope) {
                        $match->where('e.school_id', $scope->school_id)
                            ->where(function ($audience) use ($scope) {
                                $audience->where('e.select_type', 'school')
                                    ->orWhere(function ($class) use ($scope) {
                                        $class->where('e.select_type', 'class')
                                            ->where('e.academic_year_id', $scope->academic_year_id)
                                            ->where('e.standard_id', $scope->standard_id);
                                    });
                            });
                    });
                }
            })
            ->orderBy('e.start_date')->orderBy('e.title')
            ->get(['e.id', 'e.school_id', 'e.title', 'e.description', 'e.category', 'e.location',
                'e.start_date', 'e.end_date', 'e.allDay', 'e.image', 'e.select_type']);

        $images = DB::table('event_galleries as g')
            ->join('events as e', 'e.id', '=', 'g.event_id')
            ->whereIn('g.event_id', $events->pluck('id'))
            ->whereIn('g.school_id', $scopes->pluck('school_id')->unique())
            ->where('e.status', 'active')->whereNull('e.deleted_at')
            ->orderByDesc('g.id')
            ->get(['g.id', 'g.event_id', 'g.path', 'e.title as event_title']);

        $events->each(function ($event) use ($images, $scopes) {
            $event->institution = $scopes->firstWhere('school_id', $event->school_id)->institution ?? 'School';
            $event->photos = $images->where('event_id', $event->id)->values();
        });

        return view('tagore.parent-calendar', compact('events'));
    }



    public function gallery(Request $request): View
    {
        $userId = (int) $request->user()->id;
        abort_unless($this->roles($userId)->contains('PARENT'), 403);

        $scopes = DB::table('tagore_parent_students as ps')
            ->join('users as child', 'child.id', '=', 'ps.student_id')
            ->leftJoin('student_academics as sa', function ($join) {
                $join->on('sa.user_id', '=', 'child.id')->on('sa.school_id', '=', 'child.school_id')
                    ->whereNull('sa.deleted_at');
            })
            ->leftJoin('academic_years as ay', function ($join) {
                $join->on('ay.id', '=', 'sa.academic_year_id')->where('ay.status', 1)->whereNull('ay.deleted_at');
            })
            ->join('tagore_institutions as i', 'i.school_id', '=', 'child.school_id')
            ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')
            ->where('child.status', 'active')->whereNull('child.deleted_at')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->select('child.id as student_id', 'child.school_id', 'sa.academic_year_id',
                'sa.standardLink_id as standard_id', 'i.display_name as institution')
            ->distinct()->get();

        $photos = $scopes->isEmpty() ? collect() : DB::table('event_galleries as g')
            ->join('events as e', 'e.id', '=', 'g.event_id')
            ->whereIn('g.school_id', $scopes->pluck('school_id')->unique())
            ->where('e.status', 'active')->whereNull('e.deleted_at')
            ->where(function ($query) use ($scopes) {
                foreach ($scopes as $scope) {
                    $query->orWhere(function ($match) use ($scope) {
                        $match->where('e.school_id', $scope->school_id)
                            ->where(function ($audience) use ($scope) {
                                $audience->where('e.select_type', 'school')
                                    ->orWhere(function ($class) use ($scope) {
                                        $class->where('e.select_type', 'class')
                                            ->where('e.academic_year_id', $scope->academic_year_id)
                                            ->where('e.standard_id', $scope->standard_id);
                                    });
                            });
                    });
                }
            })
            ->orderByDesc('g.id')
            ->paginate(48)
            ->withQueryString();

        return view('tagore.parent-gallery', compact('photos'));
    }

    public function documents(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        abort_unless($roles->contains('PARENT'), 403);

        $children = DB::table('tagore_parent_students as ps')
            ->join('users as child', 'child.id', '=', 'ps.student_id')
            ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')
            ->where('child.status', 'active')->whereNull('child.deleted_at')
            ->orderBy('child.name')
            ->get(['child.id as student_id', 'child.name as student_name', 'child.school_id']);

        $institutions = DB::table('tagore_institutions')
            ->whereIn('school_id', $children->pluck('school_id')->unique())
            ->where('status', 'active')->whereNull('deleted_at')
            ->get(['id', 'school_id', 'display_name']);

        $documents = $children->isEmpty() || $institutions->isEmpty()
            ? collect()
            : DB::table('tagore_document_records as d')
                ->join('users as child', 'child.id', '=', 'd.owner_id')
                ->join('tagore_institutions as i', 'i.id', '=', 'd.institution_id')
                ->whereIn('d.owner_id', $children->pluck('student_id'))
                ->whereIn('d.institution_id', $institutions->pluck('id'))
                ->where(fn ($query) => $query->whereNull('d.owner_type')
                    ->orWhereIn('d.owner_type', ['student', 'student_profile', 'student_record']))
                ->where('d.status', 'active')->where('child.status', 'active')
                ->whereNull('child.deleted_at')->where('i.status', 'active')->whereNull('i.deleted_at')
                ->orderByDesc('d.updated_at')
                ->limit(200)
                ->get(['d.id', 'd.owner_id', 'd.title', 'd.document_type', 'd.version',
                    'd.access_json', 'd.updated_at', 'child.name as student_name',
                    'i.display_name as institution'])
                ->filter(function ($document) use ($roles) {
                    $access = json_decode((string) $document->access_json, true) ?: [];
                    return empty($access['roles']) || $roles->intersect((array) $access['roles'])->isNotEmpty();
                })->values();

        return view('tagore.parent-documents', compact('children', 'documents'));
    }

    public function studyCenter(Request $request): View
    {
        $userId = (int) $request->user()->id;
        abort_unless($this->roles($userId)->contains('PARENT'), 403);

        $children = DB::table('tagore_parent_students as ps')
            ->join('users as child', 'child.id', '=', 'ps.student_id')
            ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')
            ->where('child.status', 'active')->whereNull('child.deleted_at')
            ->orderBy('child.name')
            ->get(['child.id as student_id', 'child.name as student_name', 'child.school_id']);

        $institutions = DB::table('tagore_institutions')
            ->whereIn('school_id', $children->pluck('school_id')->unique())
            ->where('status', 'active')->whereNull('deleted_at')
            ->get(['id', 'school_id', 'display_name']);

        $courses = $institutions->isEmpty() ? collect() : DB::table('tagore_course_records as c')
            ->join('tagore_institutions as i', 'i.id', '=', 'c.institution_id')
            ->whereIn('c.institution_id', $institutions->pluck('id'))
            ->where('c.status', 'active')->where('i.status', 'active')->whereNull('i.deleted_at')
            ->orderBy('c.title')
            ->get(['c.id', 'c.institution_id', 'c.title', 'c.code', 'c.description', 'c.grade_range', 'c.fee', 'i.display_name as institution']);

        $studentIds = $children->pluck('student_id');
        $enrollments = $studentIds->isEmpty() ? collect() : DB::table('tagore_course_enrollments as ce')
            ->join('tagore_course_records as c', 'c.id', '=', 'ce.course_id')
            ->join('users as child', 'child.id', '=', 'ce.student_id')
            ->whereIn('ce.student_id', $studentIds)->where('ce.status', 'active')
            ->where('c.status', 'active')
            ->get(['ce.course_id', 'ce.student_id', 'ce.progress', 'ce.enrolled_at', 'child.name as student_name'])
            ->groupBy('course_id');

        $content = $institutions->isEmpty() ? collect() : DB::table('tagore_content_records as cr')
            ->join('tagore_institutions as i', 'i.id', '=', 'cr.institution_id')
            ->whereIn('cr.institution_id', $institutions->pluck('id'))
            ->where('cr.status', 'published')->where('i.status', 'active')->whereNull('i.deleted_at')
            ->orderByDesc('cr.id')
            ->limit(100)
            ->get(['cr.id', 'cr.institution_id', 'cr.title', 'cr.content_type', 'cr.path', 'cr.grade_range', 'cr.subject', 'i.display_name as institution']);

        return view('tagore.parent-study-center', compact('children', 'courses', 'enrollments', 'content'));
    }

    private function roles(int $userId)
    {
        return DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)
            ->where('ur.status', 'active')
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')
            ->unique()
            ->values();
    }
}
