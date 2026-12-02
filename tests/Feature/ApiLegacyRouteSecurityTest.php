<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Tests\TestCase;

class ApiLegacyRouteSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_event_detail_endpoint_requires_sanctum_and_targets_the_scoped_controller_action(): void
    {
        $this->getJson('/api/events/show/details/123')->assertUnauthorized();

        $route = app('router')->getRoutes()->match(Request::create('/api/events/show/details/123', 'GET'));
        $this->assertStringContainsString('EventsController@show', $route->getActionName());
        $this->assertStringNotContainsString('showdetails', $route->getActionName());
    }
}
