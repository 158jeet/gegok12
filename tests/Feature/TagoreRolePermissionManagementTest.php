<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreRolePermissionManagementTest extends TestCase
{
    private User $owner;
    private User $teacher;

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        $this->owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $this->teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    public function test_owner_can_create_custom_role_with_audited_permissions(): void
    {
        $permissionIds = DB::table('tagore_permissions')
            ->whereIn('code', ['dashboard.view', 'task.view'])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->actingAs($this->owner)->post(route('tagore.admin.roles.store'), [
            'name' => 'Hostel Superintendent',
            'code' => 'HOSTEL_SUPERINTENDENT_CUSTOM_TEST',
            'description' => 'Manages hostel operations within an assigned institution.',
            'permissions' => $permissionIds,
        ])->assertRedirect();

        $role = DB::table('tagore_roles')->where('code', 'HOSTEL_SUPERINTENDENT_CUSTOM_TEST')->first();
        $this->assertNotNull($role);
        $this->assertFalse((bool) $role->is_system);
        $this->assertSame(count($permissionIds), DB::table('tagore_role_permissions')->where('role_id', $role->id)->count());
        $this->assertDatabaseHas('tagore_audit_events', [
            'action' => 'role.created',
            'entity_type' => 'TagoreRole',
            'entity_id' => $role->id,
        ]);
    }

    public function test_owner_can_update_operational_role_permissions_and_audit_the_change(): void
    {
        $roleId = (int) DB::table('tagore_roles')->where('code', 'TEACHER')->value('id');
        $permissionIds = DB::table('tagore_permissions')
            ->whereIn('code', ['dashboard.view', 'report.export'])
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $this->actingAs($this->owner)->patch(route('tagore.admin.roles.permissions', $roleId), [
            'permissions' => $permissionIds,
        ])->assertRedirect();

        $this->assertSame(count($permissionIds), DB::table('tagore_role_permissions')->where('role_id', $roleId)->count());
        $this->assertDatabaseHas('tagore_role_permissions', [
            'role_id' => $roleId,
            'permission_id' => DB::table('tagore_permissions')->where('code', 'report.export')->value('id'),
        ]);
        $this->assertDatabaseHas('tagore_audit_events', [
            'action' => 'role.permissions.updated',
            'entity_type' => 'TagoreRole',
            'entity_id' => $roleId,
        ]);
    }

    public function test_owner_permissions_are_locked_and_non_owner_cannot_manage_roles(): void
    {
        $ownerRoleId = (int) DB::table('tagore_roles')->where('code', 'OWNER')->value('id');
        $before = DB::table('tagore_role_permissions')->where('role_id', $ownerRoleId)->count();
        $permissionId = (int) DB::table('tagore_permissions')->where('code', 'dashboard.view')->value('id');

        $this->actingAs($this->owner)->patch(route('tagore.admin.roles.permissions', $ownerRoleId), [
            'permissions' => [$permissionId],
        ])->assertStatus(422);
        $this->assertSame($before, DB::table('tagore_role_permissions')->where('role_id', $ownerRoleId)->count());

        $teacherRoleId = (int) DB::table('tagore_roles')->where('code', 'TEACHER')->value('id');
        $this->actingAs($this->teacher)->patch(route('tagore.admin.roles.permissions', $teacherRoleId), [
            'permissions' => [$permissionId],
        ])->assertForbidden();
        $this->actingAs($this->owner)->get(route('tagore.admin'))
            ->assertOk()
            ->assertSee('Roles & permissions', false)
            ->assertSee('Account access & password management', false)
            ->assertSee('Disable')
            ->assertDontSee('user.manage', false)
            ->assertDontSee('scope.manage', false);

        $restrictedUserPermission = (int) DB::table('tagore_permissions')->where('code', 'user.manage')->value('id');
        $this->actingAs($this->owner)->post(route('tagore.admin.roles.store'), [
            'name' => 'Second Admin Attempt',
            'code' => 'SECOND_ADMIN_ATTEMPT',
            'permissions' => [$restrictedUserPermission],
        ])->assertStatus(422);
        $this->assertDatabaseMissing('tagore_roles', ['code' => 'SECOND_ADMIN_ATTEMPT']);

        $restrictedScopePermission = (int) DB::table('tagore_permissions')->where('code', 'scope.manage')->value('id');
        $teacherPermissionCount = DB::table('tagore_role_permissions')->where('role_id', $teacherRoleId)->count();
        $this->actingAs($this->owner)->patch(route('tagore.admin.roles.permissions', $teacherRoleId), [
            'permissions' => [$permissionId, $restrictedScopePermission],
        ])->assertStatus(422);
        $this->assertSame($teacherPermissionCount, DB::table('tagore_role_permissions')->where('role_id', $teacherRoleId)->count());
    }
}
