<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class BranchAdministrationController extends Controller
{
    private const ASSIGNABLE_ROLES = [
        'TEACHER', 'COORDINATOR', 'ACCOUNTS', 'CASHIER', 'FEE_EDITOR', 'HR',
        'LIBRARIAN', 'TRANSPORT', 'HOSTEL', 'CRM_MANAGER', 'ADMISSIONS',
        'TELECALLER', 'MARKETING', 'SECURITY', 'INVENTORY',
    ];

    private function scope(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $assignments = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
            ->where('ur.user_id', $userId)
            ->where('r.code', 'BRANCH_ADMIN')
            ->where('ur.status', 'active')
            ->where('i.status', 'active')
            ->whereNull('i.deleted_at')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->get(['i.id', 'i.school_id', 'i.display_name']);

        abort_unless($assignments->isNotEmpty(), 403);
        return [$assignments->pluck('id')->map(fn ($id) => (int) $id)->all(),
            $assignments->pluck('school_id')->map(fn ($id) => (int) $id)->unique()->values()->all(),
            $assignments];
    }

    public function index(Request $request): View
    {
        [$institutionIds, $schoolIds, $institutions] = $this->scope($request);
        $staff = DB::table('users as u')->join('schools as s', 's.id', '=', 'u.school_id')
            ->whereIn('u.school_id', $schoolIds)->whereNull('u.deleted_at')->where('u.status', 'active')
            ->whereNotIn('u.usergroup_id', [3, 4, 6, 7])->orderBy('u.name')
            ->limit(500)->get(['u.id', 'u.name', 'u.email', 'u.mobile_no', 'u.school_id', 's.name as school_name']);
        $assignments = DB::table('tagore_user_roles as ur')
            ->join('users as u', 'u.id', '=', 'ur.user_id')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
            ->whereIn('ur.institution_id', $institutionIds)
            ->whereIn('u.school_id', $schoolIds)
            ->where('ur.status', 'active')->where('r.code', '!=', 'OWNER')
            ->orderBy('u.name')->get(['ur.id', 'ur.user_id', 'ur.institution_id', 'u.name', 'u.email', 'r.name as role_name', 'r.code as role_code', 'i.display_name as institution']);
        $roles = DB::table('tagore_roles')->where('status', 'active')
            ->whereIn('code', self::ASSIGNABLE_ROLES)->orderBy('name')->get(['id', 'name', 'code']);
        return view('tagore.branch-administration', compact('institutions', 'staff', 'assignments', 'roles'));
    }

    public function assignRole(Request $request)
    {
        [$institutionIds, $schoolIds] = $this->scope($request);
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'institution_id' => ['required', 'integer'],
            'role_id' => ['required', 'integer'],
        ]);
        abort_unless(in_array((int) $data['institution_id'], $institutionIds, true), 403);
        $institution = DB::table('tagore_institutions')->where('id', $data['institution_id'])
            ->where('status', 'active')->whereNull('deleted_at')->first(['id', 'school_id']);
        abort_unless($institution && in_array((int) $institution->school_id, $schoolIds, true), 403);
        $user = DB::table('users')->where('id', $data['user_id'])->whereNull('deleted_at')->first(['id', 'school_id', 'usergroup_id', 'status']);
        abort_unless($user && (int) $user->school_id === (int) $institution->school_id, 422, 'Select a staff member belonging to this institution.');
        abort_unless((int) $user->id !== (int) $request->user()->id, 422, 'You cannot change your own staff role assignments.');
        abort_unless($user->status === 'active' && !in_array((int) $user->usergroup_id, [3, 4, 6, 7], true), 422, 'This account type cannot be managed by a Branch Admin.');
        $protectedAssignment = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)->where('ur.status', 'active')->whereIn('r.code', ['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN'])->exists();
        abort_unless(!$protectedAssignment, 422, 'Owner, Principal and Branch Admin accounts are protected from branch role changes.');
        $role = DB::table('tagore_roles')->where('id', $data['role_id'])->where('status', 'active')->first(['id', 'code']);
        abort_unless($role && in_array($role->code, self::ASSIGNABLE_ROLES, true), 422, 'This role is outside Branch Admin authority.');
        DB::transaction(function () use ($request, $data, $role) {
            $existing = DB::table('tagore_user_roles')->where('user_id', $data['user_id'])
                ->where('role_id', $role->id)->where('institution_id', $data['institution_id'])->lockForUpdate()->first();
            if ($existing) {
                DB::table('tagore_user_roles')->where('id', $existing->id)->update(['status' => 'active', 'start_date' => today(), 'end_date' => null, 'updated_at' => now()]);
            } else {
                DB::table('tagore_user_roles')->insert([
                    'user_id' => $data['user_id'], 'role_id' => $role->id,
                    'institution_id' => $data['institution_id'], 'status' => 'active',
                    'start_date' => today(), 'end_date' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
            DB::table('tagore_user_admin_audits')->insert([
                'actor_id' => $request->user()->id, 'target_user_id' => $data['user_id'],
                'action' => 'branch_role_assigned',
                'metadata' => json_encode(['role_code' => $role->code, 'institution_id' => (int) $data['institution_id']]),
                'created_at' => now(),
            ]);
        });
        return back()->with('success', 'Institution-scoped staff role assigned.');
    }

    public function revokeRole(Request $request, int $assignmentId)
    {
        [$institutionIds, $schoolIds] = $this->scope($request);
        $assignment = DB::table('tagore_user_roles as ur')
            ->join('users as u', 'u.id', '=', 'ur.user_id')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.id', $assignmentId)->whereIn('ur.institution_id', $institutionIds)
            ->whereIn('u.school_id', $schoolIds)->where('ur.status', 'active')
            ->whereIn('r.code', self::ASSIGNABLE_ROLES)
            ->first(['ur.id', 'ur.user_id', 'ur.institution_id', 'r.code']);
        abort_unless($assignment, 404);
        DB::transaction(function () use ($request, $assignment) {
            DB::table('tagore_user_roles')->where('id', $assignment->id)->update(['status' => 'inactive', 'end_date' => today(), 'updated_at' => now()]);
            DB::table('tagore_user_admin_audits')->insert([
                'actor_id' => $request->user()->id, 'target_user_id' => $assignment->user_id,
                'action' => 'branch_role_revoked',
                'metadata' => json_encode(['role_code' => $assignment->code, 'institution_id' => (int) $assignment->institution_id]),
                'created_at' => now(),
            ]);
        });
        return back()->with('success', 'Institution-scoped role assignment revoked.');
    }
}
