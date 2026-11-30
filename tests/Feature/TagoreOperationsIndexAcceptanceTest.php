<?php

namespace Tests\Feature;

use App\Helpers\SiteHelper;
use App\Models\User;
use Illuminate\Support\Facades\DB;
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
            ->assertSee('Institution-scoped records')
            ->assertDontSee('https://unpkg.com/sweetalert/dist/sweetalert.min.js', false)
            ->assertDontSee('/livewire/livewire.js', false)
            ->assertDontSee('vendor/livewire-alert/livewire-alert.js', false)
            ->assertDontSee('/js/vendor.js', false)
            ->assertDontSee('/js/app.js', false)
            ->assertDontSee('/js/custom.js', false)
            ->assertDontSee('new MutationObserver', false)
            ->assertSee("document.addEventListener('input'", false);
    }

    public function test_principal_can_open_institution_scoped_inventory_workspace(): void
    {
        $principal = User::query()->where('email', 'principal@tagore-demo.local')->firstOrFail();

        $this->actingAs($principal)
            ->get(route('tagore.operations.index', ['module' => 'inventory']))
            ->assertOk()
            ->assertSee('Inventory & Assets')
            ->assertSee('Institution-scoped records')
            ->assertDontSee('https://unpkg.com/sweetalert/dist/sweetalert.min.js', false)
            ->assertDontSee('/livewire/livewire.js', false)
            ->assertDontSee('vendor/livewire-alert/livewire-alert.js', false)
            ->assertDontSee('/js/vendor.js', false)
            ->assertDontSee('/js/app.js', false)
            ->assertDontSee('/js/custom.js', false)
            ->assertDontSee('new MutationObserver', false)
            ->assertSee("document.addEventListener('input'", false);
    }

    public function test_standard_order_expression_is_supported_by_sqlite(): void
    {
        $standardIds = DB::table(DB::raw('(SELECT 1 AS standard_id UNION ALL SELECT 2 AS standard_id) AS standards'))
            ->orderByRaw(SiteHelper::standardOrderSql([2, 1]))
            ->pluck('standard_id')
            ->all();

        $this->assertSame([2, 1], array_map('intval', $standardIds));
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
