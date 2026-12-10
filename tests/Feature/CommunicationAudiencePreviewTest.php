<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CommunicationAudiencePreviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_preview_only_active_recipients_in_the_selected_institution(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)->where('status', 'active')->firstOrFail();

        $this->actingAs($owner)->postJson(route('tagore.communication.audience.preview'), [
            'institution_id' => $institution->id,
            'audience_json' => json_encode(['user_ids' => [(int) $teacher->id]]),
        ])->assertOk()
            ->assertJsonPath('recipient_count', 1)
            ->assertJsonPath('requested_user_ids', 1)
            ->assertJsonPath('matched_user_ids', 1)
            ->assertJsonPath('excluded_user_ids', 0);
    }

    public function test_marketing_audience_preview_distinguishes_opted_in_and_suppressed_recipients(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $payload = [
            'institution_id' => $institution->id,
            'channel' => 'email',
            'message_type' => 'marketing',
            'audience_json' => json_encode(['user_ids' => [(int) $teacher->id]]),
        ];

        $this->actingAs($owner)->postJson(route('tagore.communication.audience.preview'), $payload)
            ->assertOk()->assertJsonPath('recipient_count', 1)
            ->assertJsonPath('eligible_recipient_count', 0)
            ->assertJsonPath('suppressed_for_missing_consent', 1);

        DB::table('tagore_communication_preferences')->insert([
            'institution_id' => $institution->id, 'user_id' => $teacher->id,
            'channel' => 'email', 'purpose' => 'marketing', 'status' => 'opted_in',
            'source' => 'self_service', 'consent_version' => '2026-12-09',
            'consented_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($owner)->postJson(route('tagore.communication.audience.preview'), $payload)
            ->assertOk()->assertJsonPath('recipient_count', 1)
            ->assertJsonPath('eligible_recipient_count', 1)
            ->assertJsonPath('suppressed_for_missing_consent', 0);
    }

    public function test_audience_preview_rejects_blank_and_out_of_scope_institution_selection(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)->where('status', 'active')->firstOrFail();

        $this->actingAs($owner)->postJson(route('tagore.communication.audience.preview'), [
            'institution_id' => $institution->id,
            'audience_json' => '{}',
        ])->assertStatus(422);

        $principal = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $otherInstitution = DB::table('tagore_institutions')
            ->where('status', 'active')
            ->where('school_id', '!=', $principal->school_id)
            ->first();

        if ($otherInstitution) {
            $this->actingAs($principal)->postJson(route('tagore.communication.audience.preview'), [
                'institution_id' => $otherInstitution->id,
                'audience_json' => json_encode(['user_ids' => [(int) $principal->id]]),
            ])->assertForbidden();
        }
    }

    public function test_campaign_creation_rejects_user_ids_that_do_not_belong_to_the_selected_institution(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)->where('status', 'active')->firstOrFail();
        $foreignUserId = 2147483000;

        $this->actingAs($owner)->post(route('tagore.communication.create'), [
            'institution_id' => $institution->id,
            'title' => 'Out of institution audience',
            'channel' => 'email',
            'audience_json' => json_encode(['user_ids' => [$foreignUserId]]),
            'message' => 'This must not be sent across institution boundaries.',
        ])->assertStatus(422);

        $this->assertDatabaseMissing('tagore_message_campaigns', ['title' => 'Out of institution audience']);
    }
}
