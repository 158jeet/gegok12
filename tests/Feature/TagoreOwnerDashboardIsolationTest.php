<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreOwnerDashboardIsolationTest extends TestCase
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

    public function test_group_control_centre_and_platform_shortcuts_are_owner_only(): void
    {
        $teacherId = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('users as u', 'u.id', '=', 'ur.user_id')
            ->where('u.status', 'active')
            ->whereNull('u.deleted_at')
            ->where('r.code', 'TEACHER')
            ->where('ur.status', 'active')
            ->value('ur.user_id');
        $accountsId = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('users as u', 'u.id', '=', 'ur.user_id')
            ->where('u.status', 'active')
            ->whereNull('u.deleted_at')
            ->where('r.code', 'ACCOUNTS')
            ->where('ur.status', 'active')
            ->value('ur.user_id');

        $this->assertNotNull($teacherId, 'A seeded Teacher account is required for dashboard isolation acceptance.');
        $this->assertNotNull($accountsId, 'A seeded Accounts account is required for dashboard isolation acceptance.');

        $ownerRoleId = (int) DB::table('tagore_roles')->where('code', 'OWNER')->value('id');
        $this->assertDatabaseMissing('tagore_user_roles', ['user_id' => $teacherId, 'role_id' => $ownerRoleId, 'status' => 'active']);
        $this->assertDatabaseMissing('tagore_user_roles', ['user_id' => $accountsId, 'role_id' => $ownerRoleId, 'status' => 'active']);

        foreach ([(int) $teacherId, (int) $accountsId] as $userId) {
            $this->actingAs(User::query()->findOrFail($userId))
                ->get(route('tagore.dashboard'))
                ->assertOk()
                ->assertDontSee('Group control centre')
                ->assertDontSee('Group fee collections')
                ->assertDontSee('Platform runtime')
                ->assertDontSee('CRM and calling')
                ->assertDontSee('Communications')
                ->assertDontSee('Website CMS')
                ->assertDontSee('Data source freshness')
                ->assertDontSee('Open fee ledger')
                ->assertDontSee('Open group reports')
                ->assertDontSee('Messaging budget alerts')
                ->assertDontSee('Communication deliveries')
                ->assertDontSee('Recent sign-ins');
        }

        $accounts = User::query()->findOrFail($accountsId);
        $allActiveInstitutionIds = DB::table('tagore_institutions as i')->join('schools as s', 's.id', '=', 'i.school_id')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->pluck('i.id')->map(fn ($id) => (int) $id)->sort()->values()->all();
        $this->actingAs($accounts)->get(route('tagore.dashboard'))
            ->assertOk()
            ->assertViewHas('institutions', fn ($visible) => $visible->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all() === $allActiveInstitutionIds)
            ->assertDontSee('Group control centre');

        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacher = User::query()->findOrFail($teacherId);
        $institutionId = (int) DB::table('tagore_user_roles')
            ->where('user_id', $teacherId)
            ->where('status', 'active')
            ->value('institution_id');
        DB::table('tagore_login_events')->insert([
            'user_id' => $teacherId,
            'institution_id' => $institutionId ?: null,
            'session_fingerprint' => hash('sha256', 'owner-dashboard-sign-in-acceptance'),
            'ip_address' => '192.0.2.10',
            'user_agent' => 'Tagore dashboard acceptance test',
            'login_at' => now()->subMinutes(4),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->get(route('tagore.dashboard'))
            ->assertOk()
            ->assertSee('Group control centre')
            ->assertSee('Group fee collections')
            ->assertSee('Platform runtime', false)
            ->assertSee('CRM and calling')
            ->assertSee('Website CMS')
            ->assertSee('Communications')
            ->assertSee('Data source freshness')
            ->assertSee('Institution registry')
            ->assertSee('Fee obligations')
            ->assertSee('Open fee ledger')
            ->assertSee('Review dues')
            ->assertSee('Open group reports')
            ->assertSee('Manage institutions')
            ->assertSee('Communication deliveries')
            ->assertSee('Messaging budget alerts')
            ->assertSee('Recent sign-ins')
            ->assertSee($teacher->name);
    }

    public function test_scoped_owner_does_not_receive_group_wide_dashboard_or_admin_shortcuts(): void
    {
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $otherInstitution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
            ->where('id', '!=', $institution->id)->first();
        if (!$otherInstitution) $this->markTestSkipped('A second active institution is required for Owner scope acceptance.');

        $scopedOwner = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 3, 'status' => 'active',
            'name' => 'QA Scoped Owner', 'email' => 'scoped-owner-'.bin2hex(random_bytes(4)).'@tagore-demo.local',
        ]);
        $ownerRoleId = (int) DB::table('tagore_roles')->where('code', 'OWNER')->value('id');
        DB::table('tagore_user_roles')->insert([
            'user_id' => $scopedOwner->id, 'role_id' => $ownerRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'start_date' => today()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($scopedOwner)->get(route('tagore.dashboard'))
            ->assertOk()
            ->assertDontSee('Group control centre')
            ->assertDontSee('Group fee collections')
            ->assertDontSee('Group administration')
            ->assertDontSee('Data source freshness')
            ->assertViewHas('ownerConsole', null)
            ->assertViewHas('institutions', fn ($visible) => $visible->pluck('id')->map(fn ($id) => (int) $id)->all() === [(int) $institution->id]);
    }

    public function test_expired_institution_role_is_removed_from_dashboard_scope(): void
    {
        $principal = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        DB::table('tagore_user_roles')->where('user_id', $principal->id)->where('status', 'active')
            ->update(['end_date' => today()->subDay()->toDateString()]);

        $this->actingAs($principal)->get(route('tagore.dashboard'))
            ->assertOk()
            ->assertViewHas('institutions', fn ($visible) => $visible->isEmpty())
            ->assertViewHas('ownerConsole', null)
            ->assertDontSee('Group control centre');
    }

    public function test_student_without_tagore_role_assignment_gets_only_their_own_school_context(): void
    {
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $student = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6, 'status' => 'active',
            'name' => 'QA Dashboard Student', 'email' => 'dashboard-student-'.bin2hex(random_bytes(4)).'@tagore-demo.local',
        ]);

        $this->actingAs($student)->get(route('tagore.dashboard'))
            ->assertOk()
            ->assertSee('Your student workspace')
            ->assertViewHas('roles', fn ($roles) => $roles->contains('STUDENT'))
            ->assertViewHas('institutions', fn ($visible) => $visible->pluck('id')->contains($institution->id))
            ->assertViewHas('erp', fn ($erp) => (float) $erp['fee_outstanding'] === 0.0)
            ->assertDontSee('Group control centre');
    }

    public function test_parent_without_tagore_role_assignment_is_scoped_to_linked_children(): void
    {
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $parent = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 7, 'status' => 'active',
            'name' => 'QA Dashboard Parent', 'email' => 'dashboard-parent-'.bin2hex(random_bytes(4)).'@tagore-demo.local',
        ]);
        $student = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6, 'status' => 'active',
            'name' => 'QA Linked Child', 'email' => 'dashboard-child-'.bin2hex(random_bytes(4)).'@tagore-demo.local',
        ]);
        DB::table('tagore_parent_students')->insert([
            'parent_user_id' => $parent->id, 'student_id' => $student->id, 'relationship' => 'parent',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($parent)->get(route('tagore.dashboard'))
            ->assertOk()
            ->assertSee('Family dashboard summary')
            ->assertViewHas('roles', fn ($roles) => $roles->contains('PARENT'))
            ->assertViewHas('stats', fn ($stats) => $stats['children'] === 1)
            ->assertViewHas('institutions', fn ($visible) => $visible->pluck('id')->contains($institution->id))
            ->assertDontSee('Group control centre');
    }

    public function test_branch_admin_is_limited_to_assigned_institutions_and_cannot_open_group_admin(): void
    {
        $branchAdmin = User::query()->where('email', 'branch-admin@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $branchRoleId = (int) DB::table('tagore_roles')->where('code', 'BRANCH_ADMIN')->value('id');
        $secondInstitution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
            ->whereNotIn('id', DB::table('tagore_user_roles')->where('user_id', $branchAdmin->id)->where('role_id', $branchRoleId)->where('status', 'active')->select('institution_id'))
            ->orderBy('id')->first();
        $this->assertNotNull($secondInstitution, 'A second institution is required to verify multi-institution Branch Admin membership.');
        DB::table('tagore_user_roles')->updateOrInsert(
            ['user_id' => $branchAdmin->id, 'role_id' => $branchRoleId, 'institution_id' => $secondInstitution->id],
            ['status' => 'active', 'start_date' => today()->toDateString(), 'end_date' => null, 'created_at' => now(), 'updated_at' => now()]
        );
        $assignedIds = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $branchAdmin->id)->where('ur.status', 'active')
            ->where('r.code', 'BRANCH_ADMIN')->whereNotNull('ur.institution_id')
            ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $this->assertNotEmpty($assignedIds, 'Branch Admin must have at least one institution assignment.');

        $unassignedDepartment = DB::table('tagore_departments as d')
            ->join('tagore_institutions as i', 'i.id', '=', 'd.institution_id')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->whereNotIn('d.institution_id', $assignedIds)
            ->where('d.status', 'active')
            ->first(['d.id']);
        $this->assertNotNull($unassignedDepartment, 'An unassigned institution department is required for isolation acceptance.');

        $this->actingAs($branchAdmin)->get(route('tagore.dashboard'))
            ->assertOk()
            ->assertViewHas('institutions', function ($visible) use ($assignedIds) {
                return $visible->pluck('id')->map(fn ($id) => (int) $id)->sort()->values()->all()
                    === collect($assignedIds)->sort()->values()->all();
            })
            ->assertViewHas('ownerConsole', null)
            ->assertDontSee('Group control centre');

        $this->actingAs($branchAdmin)->get(route('tagore.department.profile', ['departmentId' => $unassignedDepartment->id]))
            ->assertNotFound();

        $this->actingAs($branchAdmin)->get('/tagore/admin')->assertForbidden();
    }


}
