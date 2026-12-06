<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Twilio\Security\RequestValidator;

class TwilioCommunicationCallbackTest extends TestCase
{
    private function signedPost(array $payload)
    {
        $url = rtrim((string) config('app.url'), '/') . '/tagore/communications/twilio/status';
        $validator = new RequestValidator('test-twilio-auth-token');
        return $this->withHeader('X-Twilio-Signature', $validator->computeSignature($url, $payload))
            ->post('/tagore/communications/twilio/status', $payload);
    }

    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        config(['services.twilio.token' => 'test-twilio-auth-token']);
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        parent::tearDown();
    }

    public function test_twilio_status_callback_updates_a_known_delivery_and_deduplicates_replays(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('id');
        $campaignId = DB::table('tagore_message_campaigns')->insertGetId([
            'institution_id'=>$institutionId,'title'=>'Callback test','channel'=>'sms','audience_json'=>'{}','message'=>'Test',
            'status'=>'sending','created_by'=>$owner->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $sid='SM'.str_repeat('a',32);
        $deliveryId = DB::table('tagore_message_deliveries')->insertGetId([
            'campaign_id'=>$campaignId,'user_id'=>$owner->id,'channel'=>'sms','destination'=>'+919999999999',
            'status'=>'sent','provider_reference'=>$sid,'units'=>1,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $payload=['MessageSid'=>$sid,'MessageStatus'=>'delivered'];
        $this->signedPost($payload)->assertOk()->assertJsonPath('ok',true);
        $this->signedPost($payload)->assertOk();
        $this->assertSame('delivered',DB::table('tagore_message_deliveries')->where('id',$deliveryId)->value('status'));
        $this->assertSame(1,DB::table('tagore_communication_provider_events')->where('provider_reference',$sid)->count());
    }

    public function test_twilio_callback_rejects_an_invalid_signature(): void
    {
        $this->withHeader('X-Twilio-Signature','invalid')->post('/tagore/communications/twilio/status',[
            'MessageSid'=>'SM'.str_repeat('b',32),'MessageStatus'=>'delivered',
        ])->assertForbidden();
    }
}
