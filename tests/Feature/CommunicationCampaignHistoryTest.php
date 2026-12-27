<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommunicationCampaignHistoryTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    public function test_owner_can_open_a_recipient_level_campaign_delivery_report(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();

        $campaignId = DB::table('tagore_message_campaigns')->insertGetId([
            'institution_id' => $institution->id,
            'title' => 'Recipient report acceptance',
            'channel' => 'email',
            'audience_json' => json_encode(['user_ids' => [(int) $teacher->id]]),
            'message' => 'A private delivery report should show this message only when expanded.',
            'status' => 'partial',
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tagore_message_deliveries')->insert([
            'campaign_id' => $campaignId,
            'user_id' => $teacher->id,
            'channel' => 'email',
            'destination' => 'teacher-private@example.test',
            'status' => 'delivered',
            'attempt_count' => 1,
            'sent_at' => now(),
            'delivered_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAs($owner)->get(route('tagore.communication.campaign.show', $campaignId));

        $response->assertOk()
            ->assertSee('Recipient delivery status')
            ->assertSee('Recipient report acceptance')
            ->assertSee($teacher->name)
            ->assertSee('Delivered / sent')
            ->assertDontSee('teacher-private@example.test');

        $this->actingAs($teacher)
            ->get(route('tagore.communication.campaign.show', $campaignId))
            ->assertForbidden();
    }
}
