<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\CommunicationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CommunicationInboxDeliveryTest extends TestCase
{
    use \Illuminate\Foundation\Testing\RefreshDatabase;

    public function test_successful_campaign_delivery_creates_one_private_inbox_item_and_is_idempotent(): void
    {
        Mail::fake();
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();

        $campaignId = DB::table('tagore_message_campaigns')->insertGetId([
            'institution_id' => $institution->id,
            'title' => 'Inbox integration acceptance',
            'channel' => 'email',
            'audience_json' => json_encode(['user_ids' => [(int) $teacher->id]]),
            'message' => 'This delivered message must appear in the recipient inbox.',
            'status' => 'queued',
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(CommunicationService::class);
        $first = $service->sendCampaign($campaignId);
        $this->assertSame(1, $first['sent']);
        $this->assertSame(0, $first['failed']);

        $notification = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $teacher->id)
            ->where('type', \App\Notifications\NewMessageNotification::class)
            ->first();
        $this->assertNotNull($notification);
        $this->assertStringContainsString('delivered message', $notification->data);
        $deliveryId = (int) DB::table('tagore_message_deliveries')->where('campaign_id', $campaignId)->value('id');
        $this->assertSame(1, DB::table('tagore_communication_inbox_links')->where('delivery_id', $deliveryId)->count());

        $second = $service->sendCampaign($campaignId);
        $this->assertSame(1, $second['sent']);
        $this->assertSame(1, DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $teacher->id)->count());
    }
}
