<?php

namespace Tests\Feature;

use App\Jobs\Tagore\ProcessCommunicationCampaign;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class CommunicationQueueTest extends TestCase
{
    use RefreshDatabase;

    public function test_immediate_campaign_is_queued_without_running_provider_delivery_in_the_http_request(): void
    {
        Queue::fake();

        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.communication.create'), [
            'institution_id' => $institution->id,
            'title' => 'Queued parent/staff update',
            'channel' => 'email',
            'audience_json' => json_encode(['user_ids' => [(int) $teacher->id]]),
            'message' => 'This message must be processed by the background worker.',
        ])->assertRedirect()->assertSessionHas('success');

        $campaign = DB::table('tagore_message_campaigns')->where('title', 'Queued parent/staff update')->firstOrFail();
        $this->assertSame('queued', $campaign->status);
        Queue::assertPushed(ProcessCommunicationCampaign::class, function ($job) use ($campaign) {
            return $job->campaignId === (int) $campaign->id;
        });
    }

    public function test_manual_campaign_send_queues_background_work_instead_of_sending_in_the_request(): void
    {
        Queue::fake();

        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $campaignId = DB::table('tagore_message_campaigns')->insertGetId([
            'institution_id' => $institution->id,
            'title' => 'Manual queue request',
            'channel' => 'email',
            'audience_json' => json_encode(['user_ids' => [(int) $teacher->id]]),
            'message' => 'Manual queue test.',
            'status' => 'queued',
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)->patch(route('tagore.communication.send', $campaignId))
            ->assertRedirect()
            ->assertSessionHas('success');

        Queue::assertPushed(ProcessCommunicationCampaign::class, function ($job) use ($campaignId) {
            return $job->campaignId === $campaignId;
        });
    }
}
