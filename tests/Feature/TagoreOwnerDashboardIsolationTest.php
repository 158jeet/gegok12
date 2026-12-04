<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreOwnerDashboardIsolationTest extends TestCase
{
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
}
