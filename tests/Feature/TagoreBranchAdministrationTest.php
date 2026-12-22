<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreBranchAdministrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        parent::tearDown();
    }

    private function branchAdmin(): User
    {
        return User::query()->where('email', 'branch-admin@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
    }

    private function assignedInstitution(User $admin): object
    {
        return DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
            ->where('ur.user_id', $admin->id)->where('r.code', 'BRANCH_ADMIN')
            ->where('ur.status', 'active')->where('i.status', 'active')->whereNull('i.deleted_at')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->first(['i.id', 'i.school_id']);
    }

    public function test_branch_admin_can_view_only_scoped_staff_and_assign_and_revoke_a_staff_role(): void
    {
        $admin = $this->branchAdmin();
        $institution = $this->assignedInstitution($admin);
        $this->assertNotNull($institution);
        $teacher = DB::table('users')->where('school_id', $institution->school_id)->where('usergroup_id', 5)
            ->whereNull('deleted_at')->where('id', '!=', $admin->id)->first();
        $this->assertNotNull($teacher);
        $roleId = (int) DB::table('tagore_roles')->where('code', 'TEACHER')->where('status', 'active')->value('id');

        $this->actingAs($admin)->get(route('tagore.branch-admin.staff'))
            ->assertOk()->assertSee('Branch staff administration')->assertSee($teacher->name)
            ->assertDontSee('Tagore Group profile')->assertDontSee('Create a custom role');

        $this->actingAs($admin)->post(route('tagore.branch-admin.staff.role'), [
            'user_id' => $teacher->id, 'institution_id' => $institution->id, 'role_id' => $roleId,
        ])->assertRedirect();

        $assignment = DB::table('tagore_user_roles')->where('user_id', $teacher->id)
            ->where('institution_id', $institution->id)->where('role_id', $roleId)->where('status', 'active')->first();
        $this->assertNotNull($assignment);
        $this->assertDatabaseHas('tagore_user_admin_audits', [
            'actor_id' => $admin->id, 'target_user_id' => $teacher->id, 'action' => 'branch_role_assigned',
        ]);

        $this->actingAs($admin)->delete(route('tagore.branch-admin.staff.role.revoke', $assignment->id))
            ->assertRedirect();
        $this->assertDatabaseHas('tagore_user_roles', ['id' => $assignment->id, 'status' => 'inactive']);
        $this->assertDatabaseHas('tagore_user_admin_audits', [
            'actor_id' => $admin->id, 'target_user_id' => $teacher->id, 'action' => 'branch_role_revoked',
        ]);
    }

    public function test_branch_admin_cannot_assign_roles_outside_membership_or_privileged_roles(): void
    {
        $admin = $this->branchAdmin();
        $institution = $this->assignedInstitution($admin);
        $this->assertNotNull($institution);
        $teacher = DB::table('users')->where('school_id', $institution->school_id)->where('usergroup_id', 5)->whereNull('deleted_at')->first();
        $this->assertNotNull($teacher);
        $ownerRoleId = (int) DB::table('tagore_roles')->where('code', 'OWNER')->value('id');
        $otherInstitution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
            ->whereNotIn('id', DB::table('tagore_user_roles')->where('user_id', $admin->id)->where('status', 'active')->select('institution_id'))
            ->first();

        $this->actingAs($admin)->post(route('tagore.branch-admin.staff.role'), [
            'user_id' => $teacher->id, 'institution_id' => $institution->id, 'role_id' => $ownerRoleId,
        ])->assertSessionHasErrors();

        if ($otherInstitution) {
            $this->actingAs($admin)->post(route('tagore.branch-admin.staff.role'), [
                'user_id' => $teacher->id, 'institution_id' => $otherInstitution->id, 'role_id' => $ownerRoleId,
            ])->assertForbidden();
        }
    }

    public function test_non_branch_admin_cannot_open_branch_staff_administration(): void
    {
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($teacher)->get(route('tagore.branch-admin.staff'))->assertForbidden();
    }
}
