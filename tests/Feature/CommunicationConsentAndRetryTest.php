<?php

namespace Tests\Feature;

use App\Jobs\Tagore\ProcessCommunicationCampaign;
use App\Models\User;
use App\Services\Tagore\CommunicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CommunicationConsentAndRetryTest extends TestCase
{
    use RefreshDatabase;

    private function campaign(User $owner, User $recipient, object $institution, string $type = 'marketing'): int
    {
        return (int) DB::table('tagore_message_campaigns')->insertGetId([
            'institution_id' => $institution->id,
            'title' => 'QA consent campaign '.uniqid(),
            'channel' => 'email',
            'message_type' => $type,
            'audience_json' => json_encode(['user_ids' => [(int) $recipient->id]]),
            'message' => 'A Tagore communication test.',
            'status' => 'queued',
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_marketing_delivery_is_suppressed_without_explicit_institution_and_channel_opt_in(): void
    {
        Mail::fake();
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $recipient = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $campaignId = $this->campaign($owner, $recipient, $institution);

        $result = app(CommunicationService::class)->sendCampaign($campaignId);

        $this->assertSame(['sent' => 0, 'failed' => 0, 'suppressed' => 1], $result);
        $this->assertDatabaseHas('tagore_message_deliveries', [
            'campaign_id' => $campaignId,
            'user_id' => $recipient->id,
            'status' => 'suppressed',
        ]);
        $this->assertDatabaseHas('tagore_message_campaigns', [
            'id' => $campaignId,
            'status' => 'suppressed',
            'suppressed_count' => 1,
        ]);
        Mail::assertNothingOutgoing();
    }

    public function test_marketing_delivery_runs_only_after_explicit_opt_in_and_records_attempt(): void
    {
        Mail::fake();
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $recipient = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        DB::table('tagore_communication_preferences')->insert([
            'institution_id' => $institution->id,
            'user_id' => $recipient->id,
            'channel' => 'email',
            'purpose' => 'marketing',
            'status' => 'opted_in',
            'source' => 'self_service',
            'consent_version' => '2026-12-09',
            'consented_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $campaignId = $this->campaign($owner, $recipient, $institution);

        $result = app(CommunicationService::class)->sendCampaign($campaignId);

        $this->assertSame(['sent' => 1, 'failed' => 0, 'suppressed' => 0], $result);
        $this->assertDatabaseHas('tagore_message_deliveries', [
            'campaign_id' => $campaignId,
            'user_id' => $recipient->id,
            'status' => 'sent',
            'attempt_count' => 1,
        ]);
        $this->assertDatabaseHas('tagore_message_campaigns', [
            'id' => $campaignId,
            'status' => 'sent',
            'sent_count' => 1,
            'suppressed_count' => 0,
        ]);
    }

    public function test_parent_can_withdraw_and_restore_own_channel_consent_with_append_only_events(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($parent)->get(route('tagore.communication.preferences'))
            ->assertOk()->assertSee('Marketing communication consent');

        $schoolId = DB::table('tagore_parent_students as ps')
            ->join('users as child', 'child.id', '=', 'ps.student_id')
            ->where('ps.parent_user_id', $parent->id)->where('ps.status', 'active')
            ->whereNull('child.deleted_at')->value('child.school_id');
        $institution = DB::table('tagore_institutions')->where('school_id', $schoolId)
            ->where('status', 'active')->whereNull('deleted_at')->value('id');
        $this->assertNotNull($institution);

        $this->actingAs($parent)->post(route('tagore.communication.preferences.update'), [
            'institution_id' => $institution, 'channel' => 'email', 'consent' => 1,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_communication_preferences', [
            'institution_id' => $institution, 'user_id' => $parent->id,
            'channel' => 'email', 'purpose' => 'marketing', 'status' => 'opted_in',
        ]);

        $this->actingAs($parent)->post(route('tagore.communication.preferences.update'), [
            'institution_id' => $institution, 'channel' => 'email', 'consent' => 0,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_communication_preferences', [
            'institution_id' => $institution, 'user_id' => $parent->id,
            'channel' => 'email', 'purpose' => 'marketing', 'status' => 'opted_out',
        ]);
        $this->assertSame(2, DB::table('tagore_communication_preference_events')
            ->where('institution_id', $institution)->where('user_id', $parent->id)->where('channel', 'email')->count());
    }

    public function test_campaign_job_has_bounded_retry_backoff_for_transient_provider_failures(): void
    {
        $job = new ProcessCommunicationCampaign(123);
        $this->assertSame(4, $job->tries);
        $this->assertSame([30, 120, 300], $job->backoff());
    }
}
