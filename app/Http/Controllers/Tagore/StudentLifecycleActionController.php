<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StudentLifecycleActionController extends Controller
{
    public function index(Request $request): View
    {
        [$roles, $institutionIds] = $this->scope($request);
        $this->allow($roles);
        $institutions = DB::table('tagore_institutions')
            ->whereIn('id', $institutionIds)->where('status', 'active')->whereNull('deleted_at')
            ->orderBy('display_name')->get(['id', 'display_name', 'school_id', 'tagore_group_id']);
        $actions = DB::table('tagore_student_lifecycle_actions as a')
            ->join('users as u', 'u.id', '=', 'a.student_id')
            ->leftJoin('tagore_institutions as target', 'target.id', '=', 'a.target_institution_id')
            ->whereIn('a.institution_id', $institutionIds)
            ->orderByDesc('a.id')->limit(150)
            ->get(['a.*', 'u.name as student_name', 'target.display_name as target_institution_name']);
        $reversedActionIds = DB::table('tagore_student_lifecycle_actions')
            ->whereNotNull('reverses_action_id')->pluck('reverses_action_id')->map(fn ($id) => (int) $id)->all();
        $academicYears = DB::table('academic_years as y')->join('tagore_institutions as i', 'i.school_id', '=', 'y.school_id')
            ->whereIn('i.id', $institutionIds)->where('y.status', 1)->whereNull('y.deleted_at')
            ->orderBy('i.display_name')->orderByDesc('y.start_date')
            ->get(['y.id', 'y.name', 'i.display_name as institution_name']);
        $classLinks = DB::table('standards_link as sl')->join('tagore_institutions as i', 'i.school_id', '=', 'sl.school_id')
            ->whereIn('i.id', $institutionIds)->where('sl.status', 1)->whereNull('sl.deleted_at')
            ->orderBy('i.display_name')->orderBy('sl.standard_id')->orderBy('sl.section_id')
            ->get(['sl.id', 'sl.academic_year_id', 'sl.standard_id', 'sl.section_id', 'i.display_name as institution_name']);
        $students = DB::table('student_academics as sa')->join('users as u', 'u.id', '=', 'sa.user_id')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'sa.school_id')->whereIn('i.id', $institutionIds)
            ->where('u.usergroup_id', 6)->whereNull('u.deleted_at')->distinct()->orderBy('u.name')
            ->get(['u.id', 'u.name', 'i.display_name as institution_name']);

        return view('tagore.student-lifecycle.index', compact('roles', 'institutions', 'actions', 'reversedActionIds', 'academicYears', 'classLinks', 'students'));
    }

    public function store(Request $request)
    {
        [$roles] = $this->scope($request);
        $this->allow($roles);
        $data = $request->validate([
            'action_type' => ['required', 'in:withdrawal,transfer,readmission'],
            'institution_id' => ['required', 'integer'],
            'student_id' => ['required', 'integer'],
            'source_academic_year_id' => ['required_unless:action_type,readmission', 'nullable', 'integer'],
            'target_institution_id' => ['nullable', 'integer'],
            'target_academic_year_id' => ['required_unless:action_type,withdrawal', 'nullable', 'integer'],
            'target_standard_link_id' => ['required_unless:action_type,withdrawal', 'nullable', 'integer'],
            'roll_number' => ['nullable', 'string', 'max:80'],
            'effective_on' => ['required', 'date', 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $sourceInstitution = DB::table('tagore_institutions')
            ->where('id', $data['institution_id'])->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($sourceInstitution, 404);
        $this->authorizeInstitution($request, $roles, (int) $sourceInstitution->id);

        $targetInstitution = $data['action_type'] === 'withdrawal'
            ? $sourceInstitution
            : DB::table('tagore_institutions')->where('id', $data['target_institution_id'] ?? $sourceInstitution->id)
                ->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($targetInstitution, 404);
        $this->authorizeInstitution($request, $roles, (int) $targetInstitution->id);
        abort_unless((int) $sourceInstitution->tagore_group_id === (int) $targetInstitution->tagore_group_id, 422, 'Student transfers and re-admissions are restricted to institutions in the same Tagore group.');

        $student = DB::table('users')->where('id', $data['student_id'])->where('usergroup_id', 6)
            ->whereNull('deleted_at')->first(['id', 'school_id', 'usergroup_id']);
        abort_unless($student, 404, 'Student account not found.');
        $sourceSchoolId = (int) $sourceInstitution->school_id;
        $targetSchoolId = (int) $targetInstitution->school_id;
        if (in_array($data['action_type'], ['withdrawal', 'transfer'], true)) {
            abort_unless((int) $student->school_id === $sourceSchoolId, 422, 'The student account is not currently assigned to the source institution.');
        }

        if ($data['action_type'] === 'withdrawal') {
            $sourceAcademic = DB::table('student_academics')->where('school_id', $sourceSchoolId)
                ->where('academic_year_id', $data['source_academic_year_id'])
                ->where('user_id', $student->id)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($sourceAcademic, 422, 'No active student enrolment exists for the selected institution and academic year.');
            $targetYear = null;
            $targetLink = null;
        } elseif ($data['action_type'] === 'transfer') {
            abort_if($sourceSchoolId === $targetSchoolId, 422, 'Choose a different destination institution for a transfer.');
            $sourceAcademic = DB::table('student_academics')->where('school_id', $sourceSchoolId)
                ->where('academic_year_id', $data['source_academic_year_id'])
                ->where('user_id', $student->id)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($sourceAcademic, 422, 'No active source enrolment exists for the selected academic year.');
            [$targetYear, $targetLink] = $this->targetPlacement($targetSchoolId, $data);
        } else {
            $sourceAcademic = DB::table('student_academics')->where('school_id', $targetSchoolId)
                ->where('user_id', $student->id)->whereNotNull('deleted_at')->orderByDesc('academic_year_id')->first();
            abort_unless($sourceAcademic, 422, 'Re-admission requires a prior withdrawn or archived student record in this institution.');
            $existing = DB::table('student_academics')->where('school_id', $targetSchoolId)
                ->where('academic_year_id', $data['target_academic_year_id'])->where('user_id', $student->id)
                ->whereNull('deleted_at')->exists();
            abort_if($existing, 422, 'The student already has an active enrolment in the selected academic year.');
            [$targetYear, $targetLink] = $this->targetPlacement($targetSchoolId, $data);
        }

        $previousSchoolId = (int) $student->school_id;
        $sourceDeletedAt = $sourceAcademic->deleted_at;
        $actionId = DB::transaction(function () use ($data, $sourceInstitution, $targetInstitution, $sourceAcademic, $targetYear, $targetLink, $student, $sourceSchoolId, $targetSchoolId, $request) {
            // Serialize lifecycle changes for this student and re-check the selected academic row.
            $lockedStudent = DB::table('users')->where('id', $student->id)->lockForUpdate()->first(['id', 'school_id']);
            abort_unless($lockedStudent, 404);
            $previousSchoolId = (int) $lockedStudent->school_id;
            $sourceAcademic = DB::table('student_academics')->where('id', $sourceAcademic->id)->lockForUpdate()->first();
            abort_unless($sourceAcademic, 422, 'The source academic record no longer exists.');
            if ($data['action_type'] === 'readmission') {
                abort_if($sourceAcademic->deleted_at === null, 409, 'The archived source record is no longer withdrawn.');
            } else {
                abort_if($sourceAcademic->deleted_at !== null, 409, 'The source enrolment is no longer active.');
            }
            if (in_array($data['action_type'], ['transfer', 'readmission'], true)) {
                $alreadyEnrolled = DB::table('student_academics')->where('school_id', $targetSchoolId)
                    ->where('academic_year_id', $targetYear->id)->where('user_id', $student->id)
                    ->whereNull('deleted_at')->exists();
                abort_if($alreadyEnrolled, 409, 'The student already has an active enrolment in the destination academic year.');
            }
            $sourceDeletedAt = $sourceAcademic->deleted_at;
            $targetAcademicId = null;
            if ($data['action_type'] === 'withdrawal' || $data['action_type'] === 'transfer') {
                DB::table('student_academics')->where('id', $sourceAcademic->id)->whereNull('deleted_at')
                    ->update(['deleted_at' => now(), 'updated_at' => now()]);
            }

            if (in_array($data['action_type'], ['transfer', 'readmission'], true)) {
                $attributes = (array) $sourceAcademic;
                unset($attributes['id'], $attributes['created_at'], $attributes['updated_at'], $attributes['deleted_at']);
                $attributes['school_id'] = $targetSchoolId;
                $attributes['academic_year_id'] = $targetYear->id;
                $attributes['standardLink_id'] = $targetLink->id;
                $attributes['roll_number'] = $data['roll_number'] ?? $sourceAcademic->roll_number;
                $attributes['academic_status'] = null;
                $attributes['created_at'] = now();
                $attributes['updated_at'] = now();
                $targetAcademicId = DB::table('student_academics')->insertGetId($attributes);
                DB::table('users')->where('id', $student->id)->update(['school_id' => $targetSchoolId, 'updated_at' => now()]);
            }

            return DB::table('tagore_student_lifecycle_actions')->insertGetId([
                'institution_id' => $sourceInstitution->id,
                'student_id' => $student->id,
                'action_type' => $data['action_type'],
                'effective_on' => $data['effective_on'],
                'source_academic_id' => $sourceAcademic->id,
                'target_academic_id' => $targetAcademicId,
                'target_institution_id' => $data['action_type'] === 'withdrawal' ? null : $targetInstitution->id,
                'reason' => $data['reason'],
                'previous_school_id' => $previousSchoolId,
                'metadata_json' => json_encode(['source_deleted_at' => $sourceDeletedAt], JSON_THROW_ON_ERROR),
                'performed_by' => $request->user()->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);

        return back()->with('success', ucfirst($data['action_type']).' recorded with audit reference #'.$actionId.'.');
    }

    public function undo(Request $request, int $actionId)
    {
        [$roles] = $this->scope($request);
        $this->allow($roles);
        $action = DB::table('tagore_student_lifecycle_actions')->where('id', $actionId)->first();
        abort_unless($action && $action->action_type !== 'reversal', 404);
        $this->authorizeInstitution($request, $roles, (int) $action->institution_id);
        if ($action->target_institution_id) {
            $this->authorizeInstitution($request, $roles, (int) $action->target_institution_id);
        }
        abort_if(DB::table('tagore_student_lifecycle_actions')->where('reverses_action_id', $actionId)->exists(), 409, 'This lifecycle action has already been reversed.');
        $unreversedLaterAction = DB::table('tagore_student_lifecycle_actions as later')
            ->where('later.student_id', $action->student_id)
            ->where('later.id', '>', $actionId)
            ->where('later.action_type', '!=', 'reversal')
            ->whereNotIn('later.id', DB::table('tagore_student_lifecycle_actions')->select('reverses_action_id')->whereNotNull('reverses_action_id'))
            ->exists();
        abort_if($unreversedLaterAction, 409, 'A later student lifecycle action exists. Reverse later actions first.');

        DB::transaction(function () use ($action, $request) {
            $metadata = json_decode((string) $action->metadata_json, true) ?: [];
            if ($action->source_academic_id) {
                DB::table('student_academics')->where('id', $action->source_academic_id)
                    ->update(['deleted_at' => $metadata['source_deleted_at'] ?? null, 'updated_at' => now()]);
            }
            if ($action->target_academic_id) {
                DB::table('student_academics')->where('id', $action->target_academic_id)
                    ->whereNull('deleted_at')->update(['deleted_at' => now(), 'updated_at' => now()]);
            }
            if (in_array($action->action_type, ['transfer', 'readmission'], true)) {
                DB::table('users')->where('id', $action->student_id)
                    ->update(['school_id' => $action->previous_school_id, 'updated_at' => now()]);
            }
            DB::table('tagore_student_lifecycle_actions')->insert([
                'institution_id' => $action->institution_id,
                'student_id' => $action->student_id,
                'action_type' => 'reversal',
                'effective_on' => today()->toDateString(),
                'source_academic_id' => $action->source_academic_id,
                'target_academic_id' => $action->target_academic_id,
                'target_institution_id' => $action->target_institution_id,
                'reason' => 'Reversal of lifecycle action #'.$action->id,
                'previous_school_id' => $action->previous_school_id,
                'metadata_json' => json_encode(['reversed_action_type' => $action->action_type], JSON_THROW_ON_ERROR),
                'performed_by' => $request->user()->id,
                'reverses_action_id' => $action->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);

        return back()->with('success', 'Lifecycle action reversed. The original audit event remains preserved.');
    }

    private function targetPlacement(int $schoolId, array $data): array
    {
        $year = DB::table('academic_years')->where('id', $data['target_academic_year_id'])
            ->where('school_id', $schoolId)->where('status', 1)->whereNull('deleted_at')->first();
        abort_unless($year, 422, 'The destination academic year must be active and belong to the destination institution.');
        $link = DB::table('standards_link')->where('id', $data['target_standard_link_id'])
            ->where('school_id', $schoolId)->where('academic_year_id', $year->id)
            ->where('status', 1)->whereNull('deleted_at')->first();
        abort_unless($link, 422, 'The destination class and section must be active in the destination academic year.');
        return [$year, $link];
    }

    private function authorizeInstitution(Request $request, $roles, int $institutionId): void
    {
        if ($roles->contains('OWNER')) return;
        $allowed = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $request->user()->id)->where('ur.institution_id', $institutionId)
            ->where('ur.status', 'active')->where('r.status', 'active')->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR'])
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->exists();
        abort_unless($allowed, 403);
    }

    private function scope(Request $request): array
    {
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $request->user()->id)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
        $ids = $roles->contains('OWNER')
            ? DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                ->where('ur.user_id', $request->user()->id)->where('ur.status', 'active')->where('r.status', 'active')
                ->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR'])->whereNotNull('ur.institution_id')
                ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
                ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
                ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        return [$roles, $ids];
    }

    private function allow($roles): void
    {
        abort_unless($roles->contains('OWNER') || $roles->intersect(['PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);
    }
}
