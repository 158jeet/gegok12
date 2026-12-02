<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Tagore\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\View\View;

class AdministrationController extends Controller
{
    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        abort_unless($roles->contains('OWNER'), 403);

        $group = DB::table('tagore_groups')->where('code', 'TAGORE')->first();
        $availableSchools = DB::table('schools as s')
            ->whereNull('s.deleted_at')
            ->whereNotExists(function ($query) {
                $query->select(DB::raw(1))
                    ->from('tagore_institutions as ti')
                    ->whereColumn('ti.school_id', 's.id');
            })
            ->orderBy('s.name')
            ->get(['s.id', 's.name']);

        $institutionRegistry = DB::table('tagore_institutions as i')
            ->join('schools as s', 's.id', '=', 'i.school_id')
            ->whereNull('i.deleted_at')
            ->orderBy('i.display_name')
            ->get(['i.id', 'i.code', 'i.display_name', 'i.type', 'i.status', 's.id as school_id', 's.name as school_name']);
        $institutions = $institutionRegistry->where('status', 'active')->values();

        $years = DB::table('academic_years as ay')
            ->join('schools as s', 's.id', '=', 'ay.school_id')
            ->leftJoin('tagore_institutions as i', 'i.school_id', '=', 's.id')
            ->orderByDesc('ay.start_date')
            ->get(['ay.id', 'ay.school_id', 'ay.name', 'ay.start_date', 'ay.end_date', 'ay.status', 'i.id as institution_id', 'i.display_name as institution']);

        $rolesList = DB::table('tagore_roles')->where('status', 'active')->orderBy('name')->get(['id', 'name', 'code', 'description']);
        $permissions = DB::table('tagore_permissions')->orderBy('module')->orderBy('action')->get(['id', 'module', 'action', 'code', 'description']);
        $permissionsByModule = $permissions->groupBy('module');
        $rolePermissionIds = DB::table('tagore_role_permissions')->get(['role_id', 'permission_id'])
            ->groupBy('role_id')
            ->map(fn ($items) => $items->pluck('permission_id')->map(fn ($id) => (int) $id)->all());
        $departments = DB::table('tagore_departments as d')->join('tagore_institutions as i','i.id','=','d.institution_id')->where('d.status','active')->where('i.status','active')->orderBy('i.display_name')->orderBy('d.name')->get(['d.id','d.name','d.code','d.institution_id','i.school_id','i.display_name as institution']);
        $staff = DB::table('users as u')->join('schools as s','s.id','=','u.school_id')->whereNull('u.deleted_at')->whereIn('u.school_id',$institutions->pluck('school_id')->all())->orderBy('u.name')->limit(500)->get(['u.id','u.name','u.email','u.school_id','s.name as school_name']);
        $assignments = DB::table('tagore_user_roles as ur')
            ->join('users as u', 'u.id', '=', 'ur.user_id')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->leftJoin('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
            ->where('ur.status', 'active')
            ->orderBy('u.name')
            ->limit(250)
            ->get(['ur.id', 'ur.status as status', 'u.id as user_id', 'u.name', 'u.email', 'r.name as role_name', 'r.code as role_code', 'i.display_name as institution']);

        return view('tagore.administration', compact('group', 'institutions', 'institutionRegistry', 'availableSchools', 'years', 'rolesList', 'permissionsByModule', 'rolePermissionIds', 'assignments', 'departments', 'staff'));
    }

    public function storeUser(Request $request)
    {
        $this->owner($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:190', 'unique:users,email'],
            'mobile_no' => ['nullable', 'string', 'max:30'],
            'role_id' => ['required', 'integer', 'exists:tagore_roles,id'],
            'institution_id' => ['required', 'integer', 'exists:tagore_institutions,id'],
        ]);
        $role = DB::table('tagore_roles')->where('id', $data['role_id'])->where('status', 'active')->first(['id', 'code']);
        abort_unless($role && $role->code !== 'OWNER', 422, 'The Owner role is reserved for the existing Owner account and cannot be assigned here.');
        $institution = DB::table('tagore_institutions')->where('id', $data['institution_id'])->where('status', 'active')->first(['id', 'school_id']);
        abort_unless($institution, 422);
        $group = match ($role->code) {
            'PRINCIPAL' => 4,
            'TEACHER', 'COORDINATOR', 'FEE_EDITOR' => 5,
            'PARENT' => 7,
            'STUDENT' => 6,
            'ACCOUNTS' => 11,
            'CASHIER' => 13,
            default => 13,
        };
        $password = 'Tg!' . \Illuminate\Support\Str::random(5) . '-' . \Illuminate\Support\Str::random(8);
        DB::transaction(function () use ($institution, $group, $data, $password, $role, $request) {
            $id = DB::table('users')->insertGetId([
                'school_id' => $institution->school_id,
                'usergroup_id' => $group,
                'name' => trim($data['name']),
                'email' => strtolower(trim($data['email'])),
                'mobile_no' => $data['mobile_no'] ?? null,
                'password' => Hash::make($password),
                'auth_version' => 1,
                'email_verified' => 1,
                'email_verified_at' => now(),
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tagore_user_roles')->insert([
                'user_id' => $id,
                'role_id' => $role->id,
                'institution_id' => $institution->id,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tagore_user_admin_audits')->insert([
                'actor_id' => $request->user()->id,
                'target_user_id' => $id,
                'action' => 'created',
                'metadata' => json_encode(['role' => $role->code, 'institution_id' => $institution->id]),
                'created_at' => now(),
            ]);
        });
        return back()->with('issued_credentials', [
            'name' => $data['name'],
            'email' => strtolower(trim($data['email'])),
            'password' => $password,
            'message' => 'Copy this generated password now; it will not be shown again.',
        ]);
    }

    public function resetUserPassword(Request $request, int $userId)
    {
        $this->owner($request);
        $user = DB::table('users')->where('id', $userId)->whereNull('deleted_at')->first(['id', 'name', 'email']);
        abort_unless($user, 404);
        $password = 'Tg!' . \Illuminate\Support\Str::random(5) . '-' . \Illuminate\Support\Str::random(8);
        DB::transaction(function () use ($request, $userId, $password) {
            $target = User::query()->whereKey($userId)->whereNull('deleted_at')->lockForUpdate()->firstOrFail();
            $target->tokens()->delete();
            DB::table('users')->where('id', $userId)->update([
                'password' => Hash::make($password),
                'auth_version' => DB::raw('auth_version + 1'),
                'remember_token' => null,
                'updated_at' => now(),
            ]);
            DB::table('tagore_user_admin_audits')->insert([
                'actor_id' => $request->user()->id,
                'target_user_id' => $userId,
                'action' => 'password_reset',
                'metadata' => null,
                'created_at' => now(),
            ]);
        });
        app(\App\Services\Security\AccountSessionRevoker::class)->revoke($userId);
        return back()->with('issued_credentials', [
            'name' => $user->name,
            'email' => $user->email,
            'password' => $password,
            'message' => 'New password generated. Share securely and ask the user to change it after signing in.',
        ]);
    }

    public function updateUserStatus(Request $request, int $userId)
    {
        $this->owner($request);
        $data=$request->validate(['status'=>['required','in:active,disabled']]);
        abort_if((int)$userId===(int)$request->user()->id,422,'You cannot disable your own account.');
        abort_unless(DB::table('users')->where('id',$userId)->whereNull('deleted_at')->exists(),404);
        $changed = DB::transaction(function () use ($request, $userId, $data) {
            $target = User::query()->whereKey($userId)->whereNull('deleted_at')->lockForUpdate()->firstOrFail();
            $nextStatus = $data['status'] === 'disabled' ? 'inactive' : 'active';
            $updates = ['status' => $nextStatus, 'updated_at' => now()];
            if ($target->status !== $nextStatus) {
                $updates['remember_token'] = null;
                $updates['auth_version'] = DB::raw('auth_version + 1');
                if ($nextStatus === 'inactive') {
                    $target->tokens()->delete();
                }
            }
            DB::table('users')->where('id', $userId)->update($updates);
            DB::table('tagore_user_admin_audits')->insert(['actor_id'=>$request->user()->id,'target_user_id'=>$userId,'action'=>$data['status']==='active'?'enabled':'disabled','metadata'=>null,'created_at'=>now()]);
            return $target->status !== $nextStatus;
        });
        if ($changed) {
            app(\App\Services\Security\AccountSessionRevoker::class)->revoke($userId);
            }
        return back()->with('success','User account status updated.');
    }

    public function storeInstitution(Request $request)
    {
        $this->owner($request);
        $data = $request->validate([
            'school_id' => ['required', 'integer', 'exists:schools,id'],
            'code' => ['required', 'string', 'max:50'],
            'display_name' => ['required', 'string', 'max:150'],
            'type' => ['nullable', 'string', 'max:50'],
        ]);
        $groupId = DB::table('tagore_groups')->where('code', 'TAGORE')->value('id');
        abort_unless($groupId, 422);
        abort_if(DB::table('tagore_institutions')->where('school_id', $data['school_id'])->exists(), 422, 'This GegoK12 school is already linked to a Tagore institution.');
        $code = strtoupper(trim($data['code']));
        abort_if(DB::table('tagore_institutions')->where('tagore_group_id', $groupId)->whereRaw('UPPER(code) = ?', [$code])->exists(), 422, 'Institution code already exists.');
        DB::table('tagore_institutions')->insert([
            'tagore_group_id' => $groupId,
            'school_id' => $data['school_id'],
            'code' => $code,
            'display_name' => $data['display_name'],
            'type' => $data['type'] ?: 'school',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return back()->with('success', 'Institution added.');
    }

    public function updateGroup(Request $request, AuditService $audit)
    {
        $this->owner($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'legal_name' => ['nullable', 'string', 'max:190'],
            'email' => ['nullable', 'email', 'max:190'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string', 'max:2000'],
        ]);

        $group = DB::table('tagore_groups')->where('code', 'TAGORE')->first();
        abort_unless($group, 404);

        $old = [
            'name' => $group->name,
            'legal_name' => $group->legal_name,
            'email' => $group->email,
            'phone' => $group->phone,
            'address' => $group->address,
        ];
        $new = [
            'name' => trim($data['name']),
            'legal_name' => $data['legal_name'] ?? null,
            'email' => $data['email'] ?? null,
            'phone' => $data['phone'] ?? null,
            'address' => $data['address'] ?? null,
        ];

        DB::transaction(function () use ($request, $audit, $group, $old, $new): void {
            DB::table('tagore_groups')->where('id', $group->id)->update($new + ['updated_at' => now()]);
            $audit->record($request, 'group.settings.updated', 'TagoreGroup', (int) $group->id, null, $old, $new);
        });

        return back()->with('success', 'Group profile and contact settings updated.');
    }

    public function updateInstitution(Request $request, int $institutionId, AuditService $audit)
    {
        $this->owner($request);
        $data = $request->validate([
            'display_name' => ['required', 'string', 'max:150'],
            'type' => ['nullable', 'string', 'max:50'],
            'status' => ['required', 'in:active,inactive'],
        ]);

        DB::transaction(function () use ($request, $audit, $institutionId, $data): void {
            $institution = DB::table('tagore_institutions')
                ->where('id', $institutionId)
                ->whereNull('deleted_at')
                ->lockForUpdate()
                ->first(['id', 'status', 'display_name', 'type']);
            abort_unless($institution, 404);

            if ($data['status'] === 'inactive' && $institution->status === 'active') {
                $activeCount = DB::table('tagore_institutions')
                    ->where('status', 'active')
                    ->whereNull('deleted_at')
                    ->lockForUpdate()
                    ->count();
                abort_if($activeCount <= 1, 422, 'At least one active institution must remain in the Tagore Group.');
            }

            $old = [
                'display_name' => $institution->display_name,
                'type' => $institution->type,
                'status' => $institution->status,
            ];
            $new = [
                'display_name' => trim($data['display_name']),
                'type' => $data['type'] ?? null,
                'status' => $data['status'],
            ];

            DB::table('tagore_institutions')->where('id', $institutionId)->update($new + ['updated_at' => now()]);
            $audit->record($request, 'institution.settings.updated', 'TagoreInstitution', $institutionId, $institutionId, $old, $new);
        });

        return back()->with('success', 'Institution settings updated. Existing student and finance records were preserved.');
    }

    public function storeAcademicYear(Request $request)
    {
        $this->owner($request);
        $data = $request->validate([
            'institution_id' => ['required', 'integer', 'exists:tagore_institutions,id'],
            'name' => ['required', 'string', 'max:100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after:start_date'],
            'status' => ['required', 'in:active,inactive'],
        ]);
        $institution = DB::table('tagore_institutions')->where('id', $data['institution_id'])->where('status', 'active')->first(['id', 'school_id']);
        abort_unless($institution, 422, 'Select an active institution.');
        $schoolId = $institution->school_id;
        abort_if(DB::table('academic_years')->where('school_id', $schoolId)->where('name', trim($data['name']))->exists(), 422, 'Academic year already exists for this institution.');
        DB::table('academic_years')->insert([
            'school_id' => $schoolId,
            'name' => $data['name'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'status' => $data['status'],
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        return back()->with('success', 'Academic year added.');
    }

    public function storeDepartment(Request $request)
    {
        $this->owner($request);
        $data = $request->validate([
            'institution_id' => ['required', 'integer', 'exists:tagore_institutions,id'],
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:50'],
        ]);
        abort_unless(DB::table('tagore_institutions')->where('id', $data['institution_id'])->where('status', 'active')->exists(), 422);
        $code = strtoupper(trim($data['code']));
        abort_if(DB::table('tagore_departments')->where('institution_id', $data['institution_id'])->where('code', $code)->exists(), 422, 'Department code already exists in this institution.');
        DB::table('tagore_departments')->insert([
            'institution_id' => $data['institution_id'], 'name' => trim($data['name']), 'code' => $code,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('success', 'Department added.');
    }

    public function assignDepartment(Request $request)
    {
        $this->owner($request);
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'department_id' => ['required', 'integer', 'exists:tagore_departments,id'],
            'designation' => ['nullable', 'string', 'max:120'],
            'is_primary' => ['nullable', 'boolean'],
        ]);
        $department = DB::table('tagore_departments as d')->join('tagore_institutions as i','i.id','=','d.institution_id')
            ->where('d.id',$data['department_id'])->where('d.status','active')->where('i.status','active')
            ->first(['d.id','d.institution_id','i.school_id']);
        abort_unless($department, 422);
        abort_unless(DB::table('users')->where('id',$data['user_id'])->where('school_id',$department->school_id)->exists(), 422, 'User must belong to the selected institution school.');
        if (!empty($data['is_primary'])) {
            DB::table('tagore_user_departments')->where('user_id',$data['user_id'])->where('status','active')->update(['is_primary'=>false,'updated_at'=>now()]);
        }
        DB::table('tagore_user_departments')->updateOrInsert(
            ['user_id'=>$data['user_id'],'department_id'=>$data['department_id']],
            ['designation'=>$data['designation'] ?? null,'is_primary'=>!empty($data['is_primary']),'status'=>'active','created_at'=>now(),'updated_at'=>now()]
        );
        return back()->with('success', 'Department assignment saved.');
    }

    public function assignRole(Request $request)
    {
        $this->owner($request);
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'role_id' => ['required', 'integer', 'exists:tagore_roles,id'],
            'institution_id' => ['nullable', 'integer', 'exists:tagore_institutions,id'],
        ]);
        $role = DB::table('tagore_roles')->where('id', $data['role_id'])->where('status', 'active')->first(['id', 'code']);
        abort_unless($role, 422, 'Select an active role.');
        abort_unless($role->code !== 'OWNER', 422, 'The Owner role is reserved for the existing Owner account and cannot be assigned here.');

        $targetIsOwner = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $data['user_id'])
            ->where('ur.status', 'active')
            ->where('r.code', 'OWNER')
            ->exists();
        abort_unless(!$targetIsOwner, 422, 'The existing Owner account role assignment is protected.');

        abort_unless(!empty($data['institution_id']), 422, 'An institution is required for this role.');
        if ($data['institution_id']) {
            $schoolId = DB::table('tagore_institutions')->where('id', $data['institution_id'])->where('status', 'active')->value('school_id');
            abort_unless($schoolId, 422, 'Select an active institution.');
            abort_unless(DB::table('users')->where('id', $data['user_id'])->where('school_id', $schoolId)->exists(), 422, 'User must belong to the selected institution school.');
        }
        DB::transaction(function () use ($request, $data, $role) {
            DB::table('tagore_user_roles')->updateOrInsert(
                ['user_id' => $data['user_id'], 'role_id' => $data['role_id'], 'institution_id' => $data['institution_id']],
                ['status' => 'active', 'updated_at' => now(), 'created_at' => now()]
            );

            DB::table('tagore_user_admin_audits')->insert([
                'actor_id' => $request->user()->id,
                'target_user_id' => $data['user_id'],
                'action' => 'role_assigned',
                'metadata' => json_encode([
                    'role_code' => $role->code,
                    'institution_id' => $data['institution_id'],
                ]),
                'created_at' => now(),
            ]);
        });
        return back()->with('success', 'Role assignment saved.');
    }

    public function storeRole(Request $request, AuditService $audit)
    {
        $this->owner($request);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'code' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z][A-Za-z0-9_]*$/'],
            'description' => ['nullable', 'string', 'max:500'],
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['required', 'integer', 'distinct', 'exists:tagore_permissions,id'],
        ]);

        $code = strtoupper(trim($data['code']));
        abort_if($code === 'OWNER' || DB::table('tagore_roles')->where('code', $code)->exists(), 422,
            'Role code is reserved or already exists.');
        $permissionIds = collect($data['permissions'])->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        $this->assertNonOwnerPermissions($permissionIds);

        DB::transaction(function () use ($request, $audit, $data, $code, $permissionIds): void {
            $roleId = DB::table('tagore_roles')->insertGetId([
                'name' => trim($data['name']),
                'code' => $code,
                'description' => $data['description'] ?? null,
                'is_system' => false,
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('tagore_role_permissions')->insert(array_map(
                fn ($permissionId) => ['role_id' => $roleId, 'permission_id' => $permissionId],
                $permissionIds
            ));

            $audit->record($request, 'role.created', 'TagoreRole', (int) $roleId, null, null, [
                'name' => trim($data['name']),
                'code' => $code,
                'permission_ids' => $permissionIds,
            ]);
        });

        return back()->with('success', 'Custom role created with the selected permissions.');
    }

    public function updateRolePermissions(Request $request, int $roleId, AuditService $audit)
    {
        $this->owner($request);
        $role = DB::table('tagore_roles')->where('id', $roleId)->where('status', 'active')->first(['id', 'code']);
        abort_unless($role, 404);
        abort_if($role->code === 'OWNER', 422, 'The global Owner permissions are protected and cannot be changed.');

        $data = $request->validate([
            'permissions' => ['required', 'array', 'min:1'],
            'permissions.*' => ['required', 'integer', 'distinct', 'exists:tagore_permissions,id'],
        ]);
        $permissionIds = collect($data['permissions'])->map(fn ($id) => (int) $id)->unique()->sort()->values()->all();
        $this->assertNonOwnerPermissions($permissionIds);

        DB::transaction(function () use ($request, $audit, $roleId, $permissionIds): void {
            $oldPermissionIds = DB::table('tagore_role_permissions')
                ->where('role_id', $roleId)
                ->orderBy('permission_id')
                ->pluck('permission_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            DB::table('tagore_role_permissions')->where('role_id', $roleId)->delete();
            DB::table('tagore_role_permissions')->insert(array_map(
                fn ($permissionId) => ['role_id' => $roleId, 'permission_id' => $permissionId],
                $permissionIds
            ));

            $audit->record($request, 'role.permissions.updated', 'TagoreRole', $roleId, null,
                ['permission_ids' => $oldPermissionIds],
                ['permission_ids' => $permissionIds]
            );
        });

        return back()->with('success', 'Role permissions updated and audited.');
    }

    private function assertNonOwnerPermissions(array $permissionIds): void
    {
        $restrictedPermission = DB::table('tagore_permissions')
            ->whereIn('code', ['user.manage', 'scope.manage'])
            ->whereIn('id', $permissionIds)
            ->exists();

        abort_unless(!$restrictedPermission, 422,
            'User and scope administration permissions are reserved for the protected Owner account.');
    }

    private function owner(Request $request): void
    {
        abort_unless($this->roles((int) $request->user()->id)->contains('OWNER'), 403);
    }

    private function roles(int $userId)
    {
        return DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')->where('ur.user_id', $userId)->where('ur.status', 'active')->pluck('r.code')->unique()->values();
    }
}
