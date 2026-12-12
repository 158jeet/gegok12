<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecruitmentController extends Controller
{
    private const MANAGERS = ['OWNER', 'PRINCIPAL', 'HR', 'COORDINATOR'];
    private const STAGES = ['screening', 'interview', 'offered', 'hired', 'rejected', 'withdrawn'];

    public function index(Request $request)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(self::MANAGERS)->isNotEmpty(), 403);

        $query = DB::table('tagore_recruitment_candidates as c')
            ->join('tagore_institutions as i', 'i.id', '=', 'c.institution_id')
            ->leftJoin('users as e', 'e.id', '=', 'c.employee_user_id')
            ->whereIn('c.institution_id', $institutionIds);
        if ($request->filled('status')) $query->where('c.status', $request->string('status')->toString());
        if ($request->filled('q')) {
            $term = '%'.trim($request->string('q')->toString()).'%';
            $query->where(function ($q) use ($term) {
                $q->where('c.full_name', 'like', $term)->orWhere('c.position', 'like', $term)
                    ->orWhere('c.email', 'like', $term)->orWhere('c.phone', 'like', $term);
            });
        }
        $candidates = $query->orderByDesc('c.updated_at')->limit(300)
            ->get(['c.*', 'i.display_name as institution_name', 'e.name as employee_name']);
        $institutions = DB::table('tagore_institutions')->whereIn('id', $institutionIds)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('display_name')
            ->get(['id', 'display_name', 'school_id']);
        $staff = DB::table('users as u')->join('tagore_user_roles as ur', 'ur.user_id', '=', 'u.id')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->whereIn('ur.institution_id', $institutionIds)->where('ur.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->where('r.status', 'active')->whereIn('r.code', ['TEACHER', 'PRINCIPAL', 'COORDINATOR', 'HR', 'ACCOUNTS'])
            ->where('u.status', 'active')->whereNull('u.deleted_at')->distinct()->orderBy('u.name')
            ->get(['u.id', 'u.name', 'ur.institution_id']);
        $counts = DB::table('tagore_recruitment_candidates')->whereIn('institution_id', $institutionIds)
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');
        return view('tagore.recruitment.index', compact('roles', 'candidates', 'institutions', 'staff', 'counts'));
    }

    public function store(Request $request)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(self::MANAGERS)->isNotEmpty(), 403);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'full_name' => ['required', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:32'],
            'position' => ['required', 'string', 'max:160'],
            'employment_type' => ['required', 'in:full_time,part_time,contract,temporary'],
            'experience_years' => ['required', 'numeric', 'min:0', 'max:60'],
            'expected_salary' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'notice_period_days' => ['nullable', 'integer', 'min:0', 'max:365'],
            'source' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ]);
        abort_unless(in_array((int) $data['institution_id'], $institutionIds, true), 403);
        $institution = DB::table('tagore_institutions')->where('id', $data['institution_id'])
            ->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($institution, 404);
        if (!empty($data['email']) && DB::table('tagore_recruitment_candidates')
            ->where('institution_id', $institution->id)->where('email', $data['email'])->exists()) {
            throw ValidationException::withMessages(['email' => 'A candidate with this email already exists for this institution.']);
        }

        DB::transaction(function () use ($data, $request) {
            $candidateId = DB::table('tagore_recruitment_candidates')->insertGetId($data + [
                'status' => 'applied', 'created_by' => $request->user()->id,
                'updated_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->event($candidateId, (int) $data['institution_id'], $request, 'created', null, 'applied', [
                'position' => $data['position'], 'employment_type' => $data['employment_type'],
                'experience_years' => $data['experience_years'], 'source' => $data['source'] ?? null,
            ]);
        });
        return back()->with('success', 'Candidate added to the recruitment pipeline.');
    }

    public function stage(Request $request, int $candidateId)
    {
        [$roles, $institutionIds] = $this->context($request);
        abort_unless($roles->intersect(self::MANAGERS)->isNotEmpty(), 403);
        $data = $request->validate([
            'status' => ['required', 'in:screening,interview,offered,hired,rejected,withdrawn'],
            'interview_at' => ['nullable', 'date'],
            'interview_feedback' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'employee_user_id' => ['nullable', 'integer'],
        ]);

        DB::transaction(function () use ($candidateId, $institutionIds, $request, $data) {
            $candidate = DB::table('tagore_recruitment_candidates')->where('id', $candidateId)
                ->whereIn('institution_id', $institutionIds)->lockForUpdate()->first();
            abort_unless($candidate, 404);
            abort_if(in_array($candidate->status, ['hired', 'rejected', 'withdrawn'], true), 409, 'Closed candidates cannot be moved to another stage.');
            $allowed = [
                'applied' => ['screening', 'rejected', 'withdrawn'],
                'screening' => ['interview', 'rejected', 'withdrawn'],
                'interview' => ['offered', 'rejected', 'withdrawn'],
                'offered' => ['hired', 'rejected', 'withdrawn'],
            ];
            abort_unless(in_array($data['status'], $allowed[$candidate->status] ?? [], true), 422, 'This recruitment stage transition is not allowed.');

            $employeeId = $data['employee_user_id'] ?? null;
            if ($data['status'] === 'hired') {
                abort_unless($employeeId, 422, 'Select the existing staff account to complete hiring.');
                $institution = DB::table('tagore_institutions')->where('id', $candidate->institution_id)->first();
                $employee = DB::table('users as u')->join('tagore_user_roles as ur', 'ur.user_id', '=', 'u.id')
                    ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                    ->where('u.id', $employeeId)->where('u.school_id', $institution->school_id)
                    ->where('u.status', 'active')->whereNull('u.deleted_at')
                    ->where('ur.institution_id', $candidate->institution_id)->where('ur.status', 'active')
                    ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
                    ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
                    ->where('r.status', 'active')->whereIn('r.code', ['TEACHER', 'PRINCIPAL', 'COORDINATOR', 'HR', 'ACCOUNTS'])
                    ->first(['u.id']);
                abort_unless($employee, 422, 'The selected employee must be active and assigned to this institution.');
            } else {
                $employeeId = null;
            }

            DB::table('tagore_recruitment_candidates')->where('id', $candidateId)->update([
                'status' => $data['status'], 'interview_at' => $data['interview_at'] ?? $candidate->interview_at,
                'interview_feedback' => $data['interview_feedback'] ?? $candidate->interview_feedback,
                'notes' => $data['notes'] ?? $candidate->notes, 'employee_user_id' => $employeeId,
                'hired_at' => $data['status'] === 'hired' ? now() : null,
                'updated_by' => $request->user()->id, 'updated_at' => now(),
            ]);
            $this->event($candidateId, (int) $candidate->institution_id, $request, 'stage_changed',
                $candidate->status, $data['status'], [
                    'employee_user_id' => $employeeId,
                    'interview_at' => $data['interview_at'] ?? null,
                    'interview_feedback' => $data['interview_feedback'] ?? null,
                ]);
        }, 3);

        return back()->with('success', 'Candidate stage and audit history updated.');
    }

    private function event(int $candidateId, int $institutionId, Request $request, string $type, ?string $from, ?string $to, array $details = []): void
    {
        DB::table('tagore_recruitment_events')->insert([
            'candidate_id' => $candidateId, 'institution_id' => $institutionId,
            'performed_by' => $request->user()->id, 'event_type' => $type,
            'from_status' => $from, 'to_status' => $to,
            'details_json' => json_encode($details), 'created_at' => now(), 'updated_at' => now(),
        ]);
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
