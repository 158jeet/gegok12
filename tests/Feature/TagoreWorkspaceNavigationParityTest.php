<?php

namespace Tests\Feature;

use App\Models\User;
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
}
