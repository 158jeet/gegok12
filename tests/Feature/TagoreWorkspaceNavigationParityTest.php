<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreWorkspaceNavigationParityTest extends TestCase
{
    public function test_owner_workspace_navigation_exposes_and_opens_all_primary_operational_modules(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();

        $response = $this->actingAs($owner)->get(route('tagore.dashboard'))->assertOk();
        $routes = [
            'tagore.learning.index',
            'tagore.cbt.manage',
            'tagore.olympiad.index',
            'tagore.diary.index',
            'tagore.meetings.index',
            'tagore.hostel.index',
            'tagore.transport.index',
            'tagore.inventory.index',
            'tagore.security.index',
            'tagore.website.index',
            'tagore.fieldwork.studio',
            'tagore.inbox.index',
        ];

        foreach ($routes as $routeName) {
            $url = route($routeName);
            $response->assertSee($url, false);
            $this->actingAs($owner)->get($url)->assertOk();
        }
    }

    public function test_hr_workspace_exposes_biometric_management_and_personal_inbox(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')
            ->where('school_id', $owner->school_id)->where('status', 'active')->first();
        $hrRoleId = DB::table('tagore_roles')->where('code', 'HR')->value('id');

        $this->assertNotNull($institution);
        $this->assertNotNull($hrRoleId);

        $hr = User::factory()->create([
            'school_id' => $owner->school_id,
            'usergroup_id' => 4,
            'name' => 'Navigation QA HR',
            'email' => 'navigation-hr-' . bin2hex(random_bytes(5)) . '@tagore-demo.local',
        ]);

        DB::table('tagore_user_roles')->insert([
            'user_id' => $hr->id,
            'role_id' => $hrRoleId,
            'institution_id' => $institution->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($hr)->get(route('tagore.dashboard'))->assertOk();
        $response->assertSee(route('tagore.biometric.index'), false);
        $response->assertSee(route('tagore.inbox.index'), false);
        $this->actingAs($hr)->get(route('tagore.biometric.index'))->assertOk();
        $this->actingAs($hr)->get(route('tagore.inbox.index'))->assertOk();
    }
}
