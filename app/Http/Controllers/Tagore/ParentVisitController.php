<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ParentVisitController extends Controller
{
    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        $isParent = $roles->contains('PARENT');
        $isManager = !$isParent && $roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'BRANCH_ADMIN'])->isNotEmpty();
        abort_unless($isParent || $isManager, 403);

        $children = $isParent ? DB::table('tagore_parent_students as ps')
            ->join('users as child', 'child.id', '=', 'ps.student_id')
            ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')
            ->where('child.status', 'active')->whereNull('child.deleted_at')
            ->orderBy('child.name')->get(['child.id', 'child.name', 'child.school_id']) : collect();

        $institutionIds = $isParent
            ? DB::table('tagore_institutions')->whereIn('school_id', $children->pluck('school_id')->unique())
                ->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : $this->managerInstitutionIds($userId, $roles);

        abort_unless($isParent || $institutionIds !== [], 403);

        $query = DB::table('tagore_parent_visit_requests as v')
            ->join('tagore_institutions as i', 'i.id', '=', 'v.institution_id')
            ->join('users as parent', 'parent.id', '=', 'v.parent_user_id')
            ->join('users as child', 'child.id', '=', 'v.student_id')
            ->leftJoin('users as decider', 'decider.id', '=', 'v.decided_by')
            ->whereIn('v.institution_id', $institutionIds)
            ->where('i.status', 'active')->whereNull('i.deleted_at');
        if ($isParent) $query->where('v.parent_user_id', $userId);

        $visits = $query->orderByRaw("CASE v.status WHEN 'pending' THEN 0 WHEN 'approved' THEN 1 ELSE 2 END")
            ->orderByDesc('v.requested_for')->limit(150)
            ->get(['v.*', 'i.display_name as institution', 'parent.name as parent_name',
                'child.name as student_name', 'decider.name as decider_name']);

        $institutions = $isParent
            ? DB::table('tagore_institutions')->whereIn('id', $institutionIds)->where('status', 'active')
                ->orderBy('display_name')->get(['id', 'display_name'])
            : collect();

        return view('tagore.parent-visits', compact('visits', 'children', 'institutions', 'isParent', 'isManager'));
    }

    public function store(Request $request)
    {
        $userId = (int) $request->user()->id;
        abort_unless($this->roles($userId)->contains('PARENT'), 403);

        $data = $request->validate([
            'student_id' => ['required', 'integer'],
            'institution_id' => ['required', 'integer'],
            'requested_for' => ['required', 'date', 'after:now', 'before:'.now()->addDays(91)->toDateTimeString()],
            'visitor_count' => ['required', 'integer', 'min:1', 'max:6'],
            'purpose' => ['required', Rule::in(['campus_tour', 'meeting', 'admission', 'records', 'other'])],
            'notes' => ['nullable', 'string', 'max:1200'],
        ]);

        $child = DB::table('tagore_parent_students as ps')
            ->join('users as child', 'child.id', '=', 'ps.student_id')
            ->where('ps.parent_user_id', $userId)->where('ps.student_id', $data['student_id'])
            ->where('ps.status', 'active')->where('child.status', 'active')->whereNull('child.deleted_at')
            ->first(['child.id', 'child.school_id']);
        abort_unless($child, 403, 'Select a child linked to your parent account.');

        $institution = DB::table('tagore_institutions')
            ->where('id', $data['institution_id'])->where('school_id', $child->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($institution, 403, 'The selected institution is not linked to this child.');

        DB::table('tagore_parent_visit_requests')->insert([
            'institution_id' => $institution->id,
            'parent_user_id' => $userId,
            'student_id' => $child->id,
            'requested_for' => Carbon::parse($data['requested_for'])->toDateTimeString(),
            'visitor_count' => $data['visitor_count'],
            'purpose' => $data['purpose'],
            'notes' => $data['notes'] ?? null,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Campus visit request submitted. The school office will confirm the visit.');
    }

    public function cancel(Request $request, int $visitId)
    {
        $userId = (int) $request->user()->id;
        abort_unless($this->roles($userId)->contains('PARENT'), 403);

        $visit = DB::table('tagore_parent_visit_requests')->where('id', $visitId)
            ->where('parent_user_id', $userId)->first();
        abort_unless($visit, 404);
        abort_unless($visit->status === 'pending', 409, 'Only pending visit requests can be cancelled.');

        DB::table('tagore_parent_visit_requests')->where('id', $visitId)->where('parent_user_id', $userId)
            ->where('status', 'pending')->update(['status' => 'cancelled', 'updated_at' => now()]);

        return back()->with('success', 'Campus visit request cancelled.');
    }

    public function decide(Request $request, int $visitId)
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        abort_unless(!$roles->contains('PARENT') && $roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'BRANCH_ADMIN'])->isNotEmpty(), 403);

        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'rejected'])],
            'decision_notes' => ['nullable', 'string', 'max:1200'],
        ]);

        $visit = DB::table('tagore_parent_visit_requests')->where('id', $visitId)->first();
        abort_unless($visit, 404);
        abort_if((int) $visit->parent_user_id === $userId, 403, 'A parent cannot approve or reject their own campus visit request.');
        abort_unless(in_array((int) $visit->institution_id, $this->managerInstitutionIds($userId, $roles), true), 403);
        abort_unless($visit->status === 'pending', 409, 'Only pending visit requests can be decided.');

        DB::table('tagore_parent_visit_requests')->where('id', $visitId)->where('status', 'pending')->update([
            'status' => $data['decision'],
            'decided_by' => $userId,
            'decided_at' => now(),
            'decision_notes' => $data['decision_notes'] ?? null,
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Campus visit request '.$data['decision'].'.');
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
        $globalOwner = $roles->contains('OWNER') && DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->whereNull('ur.institution_id')
            ->where('ur.status', 'active')->where('r.status', 'active')->where('r.code', 'OWNER')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();

        if ($globalOwner) return DB::table('tagore_institutions')->where('status', 'active')
            ->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all();

        return DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->whereIn('r.code', ['PRINCIPAL', 'COORDINATOR', 'BRANCH_ADMIN'])->whereNotNull('ur.institution_id')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
    }
}
