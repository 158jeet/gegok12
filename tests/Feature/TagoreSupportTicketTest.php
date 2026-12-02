<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreSupportTicketTest extends TestCase
{
    use RefreshDatabase;

    private function institutionFor(User $user): int
    {
        $institutionId = DB::table('tagore_user_roles')
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->whereNotNull('institution_id')
            ->value('institution_id');

        $this->assertNotNull($institutionId, 'The fixture user must have an active institution role.');

        return (int) $institutionId;
    }

    private function createTicketAs(User $requester, int $institutionId): object
    {
        $this->actingAs($requester)->post(route('tagore.support.store'), [
            'institution_id' => $institutionId,
            'subject' => 'Support desk acceptance issue',
            'category' => 'technical',
            'priority' => 'urgent',
            'description' => 'A safe test issue. No real student information.',
        ])->assertRedirect();

        return DB::table('tagore_support_tickets')->where('requester_id', $requester->id)->latest('id')->firstOrFail();
    }

    public function test_staff_can_create_a_scoped_ticket_and_owner_can_see_group_queue(): void
    {
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institutionId = $this->institutionFor($teacher);

        $ticket = $this->createTicketAs($teacher, $institutionId);

        $this->assertStringStartsWith('TAG-', $ticket->ticket_number);
        $this->assertSame('open', $ticket->status);
        $this->assertNotNull($ticket->sla_due_at);
        $this->assertGreaterThan(now()->addHours(3)->timestamp, strtotime($ticket->sla_due_at));

        $this->actingAs($teacher)->get(route('tagore.support.index'))
            ->assertOk()
            ->assertSee($ticket->ticket_number)
            ->assertSee('Support desk acceptance issue');

        $this->actingAs($owner)->get(route('tagore.support.index'))
            ->assertOk()
            ->assertSee($ticket->ticket_number)
            ->assertSee('Support desk acceptance issue');

        $this->actingAs($teacher)->patch(route('tagore.support.update', $ticket->id), [
            'status' => 'closed',
            'priority' => 'urgent',
            'assignee_id' => '',
        ])->assertForbidden();
    }

    public function test_internal_notes_are_hidden_from_requester_and_sla_is_not_extended_by_status_only_changes(): void
    {
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institutionId = $this->institutionFor($teacher);
        $ticket = $this->createTicketAs($teacher, $institutionId);

        $this->actingAs($owner)->post(route('tagore.support.reply', $ticket->id), [
            'body' => 'Internal routing note for the support team only.',
            'is_internal' => 1,
        ])->assertRedirect();

        $this->actingAs($teacher)->get(route('tagore.support.index'))
            ->assertOk()
            ->assertDontSee('Internal routing note for the support team only.');

        $this->actingAs($owner)->get(route('tagore.support.index'))
            ->assertOk()
            ->assertSee('Internal routing note for the support team only.');

        $this->actingAs($owner)->patch(route('tagore.support.update', $ticket->id), [
            'status' => 'in_progress',
            'priority' => 'urgent',
            'assignee_id' => $teacher->id,
        ])->assertRedirect();
        $firstDueAt = DB::table('tagore_support_tickets')->where('id', $ticket->id)->value('sla_due_at');

        $this->actingAs($owner)->patch(route('tagore.support.update', $ticket->id), [
            'status' => 'waiting',
            'priority' => 'urgent',
            'assignee_id' => $teacher->id,
        ])->assertRedirect();
        $secondDueAt = DB::table('tagore_support_tickets')->where('id', $ticket->id)->value('sla_due_at');

        $this->assertSame($firstDueAt, $secondDueAt);
        $this->assertDatabaseHas('tagore_support_tickets', [
            'id' => $ticket->id,
            'status' => 'waiting',
            'assignee_id' => $teacher->id,
        ]);
    }
}
