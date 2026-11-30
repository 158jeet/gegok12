<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class TagoreOperationsIndexAcceptanceTest extends TestCase
{
    public function test_owner_can_open_inventory_operations_workspace(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();

        $this->actingAs($owner)
            ->get(route('tagore.operations.index', ['module' => 'inventory']))
            ->assertOk()
            ->assertSee('Inventory & Assets')
            ->assertSee('Institution-scoped records');
    }

    public function test_principal_can_open_institution_scoped_inventory_workspace(): void
    {
        $principal = User::query()->where('email', 'principal@tagore-demo.local')->firstOrFail();

        $this->actingAs($principal)
            ->get(route('tagore.operations.index', ['module' => 'inventory']))
            ->assertOk()
            ->assertSee('Inventory & Assets')
            ->assertSee('Institution-scoped records');
    }

    public function test_owner_dashboard_api_returns_authenticated_json(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();

        $this->actingAs($owner)
            ->getJson(route('tagore.dashboard.api'))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['success', 'data']);
    }
}
