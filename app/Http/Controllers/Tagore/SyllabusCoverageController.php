<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SyllabusCoverageController extends Controller
{
    private const VIEW_ROLES = ['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR', 'TEACHER'];

    public function index(Request $request): View
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(self::VIEW_ROLES)->isNotEmpty(), 403);

        $institutions = DB::table('tagore_institutions')
            ->whereIn('id', $institutionIds)->where('status', 'active')->whereNull('deleted_at')
            ->orderBy('display_name')->get(['id', 'display_name', 'school_id']);

        $classQuery = DB::table('standards_link as sl')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'sl.school_id')
            ->join('standards as st', 'st.id', '=', 'sl.standard_id')
            ->join('sections as se', 'se.id', '=', 'sl.section_id')
            ->whereIn('i.id', $institutionIds)
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->where('sl.status', 1)->whereNull('sl.deleted_at');
        if ($roles->contains('TEACHER') && $roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isEmpty()) {
            $classQuery->where(fn ($query) => $this->applyTeacherClassScope($query, (int) $request->user()->id));
        }
        $classes = $classQuery->orderBy('i.display_name')->orderBy('st.order')->orderBy('se.name')
            ->get(['sl.id', 'i.id as institution_id', 'i.display_name as institution_name', 'sl.academic_year_id', 'sl.school_id', 'sl.standard_id', 'sl.section_id', 'st.name as standard_name', 'se.name as section_name']);

        $schoolIds = $institutions->pluck('school_id')->unique()->values();
        $subjects = DB::table('subjects as sub')
            ->whereIn('sub.school_id', $schoolIds)->where('sub.status', 1)->whereNull('sub.deleted_at')
            ->orderBy('sub.name')->get(['sub.id', 'sub.school_id', 'sub.academic_year_id', 'sub.standard_id', 'sub.section_id', 'sub.name']);

        $unitQuery = DB::table('tagore_syllabus_units as u')
            ->join('tagore_institutions as i', 'i.id', '=', 'u.institution_id')
            ->join('standards_link as sl', 'sl.id', '=', 'u.standard_link_id')
            ->join('standards as st', 'st.id', '=', 'sl.standard_id')
            ->join('sections as se', 'se.id', '=', 'sl.section_id')
            ->join('subjects as sub', 'sub.id', '=', 'u.subject_id')
            ->leftJoin('tagore_syllabus_coverage as c', 'c.unit_id', '=', 'u.id')
            ->whereIn('u.institution_id', $institutionIds)->where('u.status', 'active');
        if ($roles->contains('TEACHER') && $roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isEmpty()) {
            $unitQuery->where(fn ($query) => $this->applyTeacherClassScope($query, (int) $request->user()->id, 'sl'));
        }
        $units = $unitQuery->orderBy('i.display_name')->orderBy('sl.id')->orderBy('u.sequence_no')
            ->get([
                'u.id', 'u.institution_id', 'u.title', 'u.unit_code', 'u.sequence_no', 'u.planned_sessions',
                'i.display_name as institution_name', 'sl.id as standard_link_id', 'st.name as standard_name',
                'se.name as section_name', 'sub.name as subject_name', 'c.completed_sessions', 'c.status as coverage_status',
                'c.notes', 'c.approved_at',
            ]);

        return view('tagore.syllabus.index', compact('roles', 'institutions', 'classes', 'subjects', 'units'));
    }

    public function store(Request $request)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'TEACHER'])->isNotEmpty(), 403);

        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'standard_link_id' => ['required', 'integer'],
            'subject_id' => ['required', 'integer'],
            'unit_code' => ['nullable', 'string', 'max:60'],
            'title' => ['required', 'string', 'max:190'],
            'sequence_no' => ['required', 'integer', 'min:1', 'max:1000'],
            'planned_sessions' => ['required', 'integer', 'min:1', 'max:1000'],
        ]);
        abort_unless(in_array((int) $data['institution_id'], $institutionIds, true), 403);

        $class = DB::table('standards_link as sl')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'sl.school_id')
            ->where('i.id', (int) $data['institution_id'])->where('sl.id', (int) $data['standard_link_id'])
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->where('sl.status', 1)->whereNull('sl.deleted_at')
            ->first(['i.id as institution_id', 'i.school_id', 'sl.academic_year_id', 'sl.standard_id', 'sl.section_id', 'sl.id']);
        abort_unless($class, 422, 'The selected class does not belong to this institution.');
        $this->assertTeacherClassAccess($request, $roles, (int) $class->id);

        $subjectExists = DB::table('subjects')->where('id', (int) $data['subject_id'])
            ->where('school_id', (int) $class->school_id)
            ->where('academic_year_id', (int) $class->academic_year_id)
            ->where('standard_id', (int) $class->standard_id)
            ->where('section_id', (int) $class->section_id)
            ->where('status', 1)->whereNull('deleted_at')->exists();
        abort_unless($subjectExists, 422, 'The subject must belong to the selected class and academic year.');
        abort_unless(!DB::table('tagore_syllabus_units')->where('standard_link_id', $class->id)
            ->where('subject_id', $data['subject_id'])->where('sequence_no', $data['sequence_no'])
            ->where('status', 'active')->exists(), 422, 'This sequence number is already used for the selected subject.');

        $unitId = DB::transaction(function () use ($request, $data, $class) {
            $unitId = DB::table('tagore_syllabus_units')->insertGetId([
                'institution_id' => $class->institution_id,
                'school_id' => $class->school_id,
                'academic_year_id' => $class->academic_year_id,
                'standard_link_id' => $class->id,
                'subject_id' => $data['subject_id'],
                'unit_code' => $data['unit_code'] ?? null,
                'title' => $data['title'],
                'sequence_no' => $data['sequence_no'],
                'planned_sessions' => $data['planned_sessions'],
                'created_by' => $request->user()->id,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tagore_syllabus_coverage')->insert([
                'unit_id' => $unitId,
                'completed_sessions' => 0,
                'status' => 'planned',
                'updated_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tagore_syllabus_coverage_events')->insert([
                'unit_id' => $unitId,
                'actor_user_id' => $request->user()->id,
                'previous_sessions' => 0,
                'new_sessions' => 0,
                'event_type' => 'unit_created',
                'notes' => $data['title'],
                'created_at' => now(),
            ]);

            return $unitId;
        });

        return back()->with('success', 'Syllabus unit created (#'.$unitId.').');
    }

    public function updateCoverage(Request $request, int $unitId)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'TEACHER'])->isNotEmpty(), 403);
        $data = $request->validate([
            'completed_sessions' => ['required', 'integer', 'min:0'],
            'notes' => ['nullable', 'string', 'max:4000'],
        ]);

        $unit = DB::table('tagore_syllabus_units')->where('id', $unitId)
            ->whereIn('institution_id', $institutionIds)->where('status', 'active')->first();
        abort_unless($unit, 404);
        $this->assertTeacherClassAccess($request, $roles, (int) $unit->standard_link_id);
        abort_unless((int) $data['completed_sessions'] <= (int) $unit->planned_sessions, 422,
            'Completed sessions cannot exceed planned sessions.');

        DB::transaction(function () use ($request, $unit, $data) {
            $coverage = DB::table('tagore_syllabus_coverage')->where('unit_id', $unit->id)->lockForUpdate()->first();
            abort_unless($coverage, 404);
            $previous = (int) $coverage->completed_sessions;
            $next = (int) $data['completed_sessions'];
            $submitted = $next >= (int) $unit->planned_sessions;
            $status = $submitted ? 'submitted' : ($next > 0 ? 'in_progress' : 'planned');

            DB::table('tagore_syllabus_coverage')->where('unit_id', $unit->id)->update([
                'completed_sessions' => $next,
                'status' => $status,
                'notes' => $data['notes'] ?? null,
                'updated_by' => $request->user()->id,
                'submitted_at' => $submitted ? now() : null,
                'approved_by' => null,
                'approved_at' => null,
                'updated_at' => now(),
            ]);
            DB::table('tagore_syllabus_coverage_events')->insert([
                'unit_id' => $unit->id,
                'actor_user_id' => $request->user()->id,
                'previous_sessions' => $previous,
                'new_sessions' => $next,
                'event_type' => $submitted ? 'coverage_submitted' : 'coverage_updated',
                'notes' => $data['notes'] ?? null,
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Syllabus coverage updated and recorded.');
    }

    public function approve(Request $request, int $unitId)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);

        DB::transaction(function () use ($request, $unitId, $institutionIds) {
            $unit = DB::table('tagore_syllabus_units')->where('id', $unitId)
                ->whereIn('institution_id', $institutionIds)->where('status', 'active')->first();
            abort_unless($unit, 404);
            $coverage = DB::table('tagore_syllabus_coverage')->where('unit_id', $unitId)->lockForUpdate()->first();
            abort_unless($coverage && $coverage->status === 'submitted'
                && (int) $coverage->completed_sessions >= (int) $unit->planned_sessions, 422,
                'Only fully submitted syllabus units can be approved.');
            abort_unless((int) ($coverage->updated_by ?? 0) !== (int) $request->user()->id, 403,
                'A different Owner, Principal or Coordinator must approve the coverage submission.');

            DB::table('tagore_syllabus_coverage')->where('unit_id', $unitId)->update([
                'status' => 'approved',
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'updated_by' => $request->user()->id,
                'updated_at' => now(),
            ]);
            DB::table('tagore_syllabus_coverage_events')->insert([
                'unit_id' => $unitId,
                'actor_user_id' => $request->user()->id,
                'previous_sessions' => (int) $coverage->completed_sessions,
                'new_sessions' => (int) $coverage->completed_sessions,
                'event_type' => 'coverage_approved',
                'notes' => 'Approved by '.$request->user()->name,
                'created_at' => now(),
            ]);
        });

        return back()->with('success', 'Syllabus coverage approved.');
    }

    private function assertTeacherClassAccess(Request $request, $roles, int $standardLinkId): void
    {
        if (!$roles->contains('TEACHER') || $roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty()) {
            return;
        }

        $classTeacherId = (int) DB::table('standards_link')->where('id', $standardLinkId)->value('class_teacher_id');
        $assigned = $classTeacherId === (int) $request->user()->id
            || DB::table('class_teacher_links')->where('standardLink_id', $standardLinkId)
                ->where('teacher_id', (int) $request->user()->id)->where('status', 1)->whereNull('deleted_at')->exists();
        abort_unless($assigned, 403, 'Teachers can only manage syllabus for their assigned classes.');
    }

    private function applyTeacherClassScope($query, int $userId, string $alias = 'sl'): void
    {
        $query->where(function ($scope) use ($userId, $alias) {
            $scope->where($alias.'.class_teacher_id', $userId)
                ->orWhereExists(function ($assignment) use ($userId, $alias) {
                    $assignment->selectRaw('1')->from('class_teacher_links as ctl')
                        ->whereColumn('ctl.standardLink_id', $alias.'.id')
                        ->where('ctl.teacher_id', $userId)->where('ctl.status', 1)->whereNull('ctl.deleted_at');
                });
        });
    }

    private function context(Request $request): array
    {
        $assignments = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', (int) $request->user()->id)
            ->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()));
        $roles = (clone $assignments)->pluck('r.code')->unique()->values();
        $globalOwner = (clone $assignments)->where('r.code', 'OWNER')->whereNull('ur.institution_id')->exists();
        $activeInstitutionIds = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id');
        $institutionIds = $globalOwner
            ? $activeInstitutionIds->map(fn ($id) => (int) $id)->all()
            : (clone $assignments)->whereNotNull('ur.institution_id')->whereIn('ur.institution_id', $activeInstitutionIds)
                ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        return [$roles, $institutionIds];
    }
}
