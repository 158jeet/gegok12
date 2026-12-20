<?php

namespace Tests\\Feature;

use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Tests\\TestCase;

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

    public function test_non_owner_cannot_open_the_undo_center(): void
    {
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();

        $this->actingAs($teacher)->get(route('tagore.operations.undo.index'))
            ->assertForbidden();
    }
}
