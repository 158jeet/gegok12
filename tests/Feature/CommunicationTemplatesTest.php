<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\CommunicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CommunicationTemplatesTest extends TestCase
{
    use RefreshDatabase;

    private function ownerAndInstitution(): array
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();

        return [$owner, (int) $institution->id];
    }

    private function smsTemplatePayload(?int $institutionId, array $overrides = []): array
    {
        return array_merge([
            'institution_id' => $institutionId,
            'name' => 'Fee reminder DLT template',
            'channel' => 'sms',
            'provider' => 'twilio',
            'subject' => null,
            'body' => 'Dear {{first_name}}, fee is due at {{institution}}.',
            'language' => 'en',
            'provider_template_id' => null,
            'dlt_entity_id' => '1201000000000012345',
            'dlt_template_id' => '1207160000000012345',
            'sender_id' => 'TAGORE',
            'status' => 'approved',
        ], $overrides);
    }

    public function test_sms_template_requires_dlt_references_and_freeform_sms_campaigns_are_blocked(): void
    {
        [$owner, $institutionId] = $this->ownerAndInstitution();

        $this->actingAs($owner)->post(route('tagore.communication.templates.store'), $this->smsTemplatePayload($institutionId, [
            'dlt_entity_id' => '',
            'dlt_template_id' => '',
            'sender_id' => '',
        ]))->assertStatus(422);

        $this->actingAs($owner)->post(route('tagore.communication.templates.store'), $this->smsTemplatePayload($institutionId))
            ->assertRedirect();

        $template = DB::table('tagore_communication_templates')->where('name', 'Fee reminder DLT template')->firstOrFail();
        $this->assertSame('approved', $template->status);
        $this->actingAs($owner)->get(route('tagore.communication.index'))
            ->assertOk()
            ->assertSee('Broadcast template registry')
            ->assertSee('Fee reminder DLT template')
            ->assertSee('{{first_name}}', false);

        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $audience = json_encode(['user_ids' => [(int) $teacher->id]]);

        $this->actingAs($owner)->post(route('tagore.communication.create'), [
            'institution_id' => $institutionId,
            'title' => 'Freeform SMS attempt',
            'channel' => 'sms',
            'audience_json' => $audience,
            'message' => 'This must not send without DLT approval.',
            'scheduled_at' => now()->addDay()->toDateTimeString(),
        ])->assertStatus(422);

        $this->actingAs($owner)->post(route('tagore.communication.create'), [
            'institution_id' => $institutionId,
            'title' => 'Approved fee reminder',
            'channel' => 'sms',
            'template_id' => $template->id,
            'audience_json' => $audience,
            'scheduled_at' => now()->addDay()->toDateTimeString(),
        ])->assertRedirect();

        $campaign = DB::table('tagore_message_campaigns')->where('title', 'Approved fee reminder')->firstOrFail();
        $this->assertSame((int) $template->id, (int) $campaign->template_id);
        $this->assertSame(64, strlen($campaign->template_fingerprint));
        $this->assertSame($template->body, $campaign->message);
        $this->assertSame('scheduled', $campaign->status);
    }

    public function test_template_approval_metadata_changes_invalidate_a_pending_compliance_campaign(): void
    {
        [$owner, $institutionId] = $this->ownerAndInstitution();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.communication.templates.store'), $this->smsTemplatePayload($institutionId))
            ->assertRedirect();
        $template = DB::table('tagore_communication_templates')->where('name', 'Fee reminder DLT template')->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.communication.create'), [
            'institution_id' => $institutionId,
            'title' => 'Scheduled compliance campaign',
            'channel' => 'sms',
            'template_id' => $template->id,
            'audience_json' => json_encode(['user_ids' => [(int) $teacher->id]]),
            'scheduled_at' => now()->addDay()->toDateTimeString(),
        ])->assertRedirect();
        $campaign = DB::table('tagore_message_campaigns')->where('title', 'Scheduled compliance campaign')->firstOrFail();

        DB::table('tagore_communication_templates')->where('id', $template->id)->update([
            'dlt_template_id' => '1207160000000099999',
            'updated_at' => now(),
        ]);

        try {
            app(CommunicationService::class)->sendCampaign((int) $campaign->id);
            $this->fail('A campaign with a changed approved template must not send.');
        } catch (ValidationException $exception) {
            $this->assertDatabaseHas('tagore_message_campaigns', [
                'id' => $campaign->id,
                'status' => 'failed',
            ]);
        }
    }

    public function test_approved_whatsapp_template_requires_provider_content_sid(): void
    {
        [$owner, $institutionId] = $this->ownerAndInstitution();

        $this->actingAs($owner)->post(route('tagore.communication.templates.store'), [
            'institution_id' => $institutionId,
            'name' => 'WhatsApp fee reminder',
            'channel' => 'whatsapp',
            'provider' => 'twilio',
            'body' => 'Dear {{first_name}}, your institution is {{institution}}.',
            'language' => 'en',
            'status' => 'approved',
            'provider_template_id' => '',
        ])->assertStatus(422);

        $this->actingAs($owner)->post(route('tagore.communication.templates.store'), [
            'institution_id' => $institutionId,
            'name' => 'WhatsApp fee reminder',
            'channel' => 'whatsapp',
            'provider' => 'twilio',
            'body' => 'Dear {{first_name}}, your institution is {{institution}}.',
            'language' => 'en',
            'status' => 'approved',
            'provider_template_id' => 'HX12345678901234567890123456789012',
        ])->assertRedirect();

        $this->assertDatabaseHas('tagore_communication_templates', [
            'name' => 'WhatsApp fee reminder',
            'channel' => 'whatsapp',
            'status' => 'approved',
            'provider_template_id' => 'HX12345678901234567890123456789012',
        ]);
    }
}
