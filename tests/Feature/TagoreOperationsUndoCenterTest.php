<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreOperationsUndoCenterTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_open_the_undo_center(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();

        $this->actingAs($owner)->get(route('tagore.operations.undo.index'))
            ->assertOk()
            ->assertSee('Undo Center')
            ->assertSee('Recent operations changes')
            ->assertSee('Safety rules');
    }

    public function test_owner_can_undo_a_created_operations_record_and_the_reversal_is_audited(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('status', 'active')->value('id');
        $sku = 'UNDO-' . Str::upper(Str::random(8));
        $recordId = DB::table('tagore_inventory_records')->insertGetId([
            'institution_id' => $institutionId,
            'item_name' => 'Undo Center QA item',
            'category' => 'QA',
            'sku' => $sku,
            'quantity' => 1,
            'unit' => 'piece',
            'reorder_level' => 0,
            'unit_cost' => 0,
            'vendor' => null,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $eventId = DB::table('tagore_audit_events')->insertGetId([
            'user_id' => $owner->id,
            'institution_id' => $institutionId,
            'action' => 'OPERATIONS_CREATED',
            'entity_type' => 'tagore_inventory_records',
            'entity_id' => $recordId,
            'old_values_json' => null,
            'new_values_json' => json_encode(['item_name' => 'Undo Center QA item']),
            'ip_address' => '127.0.0.1',
            'user_agent' => 'Undo Center test',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('tagore.operations.undo', $eventId))
            ->assertRedirect(route('tagore.operations.undo.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('tagore_inventory_records', ['id' => $recordId]);
        $this->assertDatabaseHas('tagore_audit_events', [
            'action' => 'OPERATIONS_UNDONE',
            'entity_type' => 'tagore_operations_undo',
            'entity_id' => $eventId,
        ]);
    }

    public function test_non_owner_cannot_open_the_undo_center(): void
    {
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();

        $this->actingAs($teacher)->get(route('tagore.operations.undo.index'))
            ->assertForbidden();

        $this->actingAs($teacher)->post(route('tagore.operations.undo', 1))
            ->assertForbidden();
    }
}
