<?php

namespace Tests\\Feature;

use App\\Models\\User;
use Illuminate\\Foundation\\Testing\\RefreshDatabase;
use Illuminate\\Support\\Facades\\DB;
use Tests\\TestCase;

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
        $foreignUser = User::factory()->create(['school_id' => $owner->school_id + 999]);

        $this->actingAs($owner)->post(route('tagore.communication.create'), [
            'institution_id' => $institution->id,
            'title' => 'Out of institution audience',
            'channel' => 'email',
            'audience_json' => json_encode(['user_ids' => [(int) $foreignUser->id]]),
            'message' => 'This must not be sent across institution boundaries.',
        ])->assertStatus(422);

        $this->assertDatabaseMissing('tagore_message_campaigns', ['title' => 'Out of institution audience']);
    }
}
