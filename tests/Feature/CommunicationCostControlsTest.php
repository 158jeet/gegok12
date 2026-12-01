<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\CommunicationCostService;
use App\Services\Tagore\CommunicationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class CommunicationCostControlsTest extends TestCase
{
    use RefreshDatabase;

    private function ownerAndInstitution(): array
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('id');

        return [$owner, $institutionId];
    }

    private function campaignAndDelivery(int $institutionId, int $userId, string $channel): array
    {
        $campaignId = DB::table('tagore_message_campaigns')->insertGetId([
            'institution_id' => $institutionId,
            'title' => 'Cost ledger test',
            'channel' => $channel,
            'audience_json' => json_encode(['user_ids' => [$userId]], JSON_THROW_ON_ERROR),
            'message' => 'Tagore test message',
            'status' => 'queued',
            'sent_count' => 0,
            'failed_count' => 0,
            'created_by' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $deliveryId = DB::table('tagore_message_deliveries')->insertGetId([
            'campaign_id' => $campaignId,
            'user_id' => $userId,
            'channel' => $channel,
            'destination' => $channel === 'email' ? 'test@example.invalid' : 'device-token',
            'status' => 'sent',
            'sent_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$campaignId, $deliveryId];
    }

    public function test_cost_ledger_uses_institution_rate_and_is_idempotent(): void
    {
        [$owner, $institutionId] = $this->ownerAndInstitution();
        [$campaignId, $deliveryId] = $this->campaignAndDelivery($institutionId, (int) $owner->id, 'email');        DB::table('tagore_communication_rate_cards')->insert([
            'institution_id' => null,
            'channel' => 'email',
            'provider' => 'smtp',
            'unit_rate' => 0.05,
            'currency' => 'INR',
            'effective_from' => now()->toDateString(),
            'status' => 'active',
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $rateId = DB::table('tagore_communication_rate_cards')->insertGetId([
            'institution_id' => $institutionId,
            'channel' => 'email',
            'provider' => 'smtp',
            'unit_rate' => 0.1250,
            'currency' => 'INR',
            'effective_from' => now()->toDateString(),
            'status' => 'active',
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $costs = app(CommunicationCostService::class);
        $costs->record($institutionId, $campaignId, $deliveryId, 'email', 'Hello', null, 1);
        $costs->record($institutionId, $campaignId, $deliveryId, 'email', 'Hello', null, 1);

        $row = DB::table('tagore_communication_cost_ledger')->where('delivery_id', $deliveryId)->first();
        $this->assertNotNull($row);
        $this->assertSame($rateId, (int) $row->rate_card_id);
        $this->assertSame('charged', $row->status);
        $this->assertEquals(0.125, (float) $row->unit_rate);
        $this->assertEquals(0.125, (float) $row->amount);
        $this->assertDatabaseCount('tagore_communication_cost_ledger', 1);
    }

    public function test_unrated_deliveries_are_visible_and_sms_segments_are_counted(): void
    {
        [$owner, $institutionId] = $this->ownerAndInstitution();
        [$campaignId, $deliveryId] = $this->campaignAndDelivery($institutionId, (int) $owner->id, 'sms');
        $costs = app(CommunicationCostService::class);
        $units = $costs->unitsFor('sms', str_repeat('A', 161));
        $costs->record($institutionId, $campaignId, $deliveryId, 'sms', str_repeat('A', 161), 'SM-test-ref', $units);

        $this->assertSame(2, $units);
        $this->assertSame(2, $costs->unitsFor('sms', str_repeat('अ', 71)));
        $this->assertSame(3, $costs->unitsFor('push', '', 3));
        $this->assertSame(2, $costs->unitsFor('sms', str_repeat('^', 81)));
        $row = DB::table('tagore_communication_cost_ledger')->where('delivery_id', $deliveryId)->first();
        $this->assertNotNull($row);
        $this->assertSame('twilio', $row->provider);
        $this->assertSame(2, (int) $row->units);
        $this->assertEquals(0, (float) $row->amount);
        $this->assertSame('unrated', $row->status);
        $this->assertSame('SM-test-ref', $row->provider_reference);
    }

    public function test_owner_can_configure_messaging_rates_and_budgets_but_principal_cannot_change_rates(): void
    {
        [$owner, $institutionId] = $this->ownerAndInstitution();
        $this->actingAs($owner)
            ->post(route('tagore.communication.rates.save'), [
                'institution_id' => $institutionId,
                'channel' => 'email',
                'provider' => 'smtp',
                'unit_rate' => 0.10,
                'currency' => 'INR',
                'effective_from' => now()->toDateString(),
            ])
            ->assertRedirect();
        $rate = DB::table('tagore_communication_rate_cards')->where('institution_id', $institutionId)->where('channel', 'email')->first();
        $this->assertNotNull($rate);

        $this->actingAs($owner)->patch(route('tagore.communication.rates.deactivate', $rate->id))->assertRedirect();
        $this->assertDatabaseHas('tagore_communication_rate_cards', ['id' => $rate->id, 'status' => 'inactive']);

        $this->actingAs($owner)
            ->post(route('tagore.communication.wallets.save'), [
                'institution_id' => $institutionId,
                'monthly_budget' => 5000,
                'low_balance_threshold' => 500,
            ])
            ->assertRedirect();
        $wallet = DB::table('tagore_communication_wallets')->where('institution_id', $institutionId)->first();
        $this->assertNotNull($wallet);
        $this->assertEquals(5000, (float) $wallet->monthly_budget);
        $this->assertEquals(500, (float) $wallet->low_balance_threshold);

        $this->actingAs($owner)->post(route('tagore.communication.wallets.save'), [
            'institution_id' => $institutionId,
            'monthly_budget' => 500,
            'low_balance_threshold' => 600,
        ])->assertStatus(422);

        $principal = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($principal)
            ->post(route('tagore.communication.rates.save'), [
                'institution_id' => $institutionId,
                'channel' => 'email',
                'provider' => 'smtp',
                'unit_rate' => 0.20,
                'currency' => 'INR',
                'effective_from' => now()->toDateString(),
            ])
            ->assertForbidden();

        $this->actingAs($principal)->patch(route('tagore.communication.rates.deactivate', $rate->id))->assertForbidden();
    }

    public function test_communication_page_shows_cost_controls_only_to_owner(): void
    {
        [$owner] = $this->ownerAndInstitution();
        $this->actingAs($owner)->get(route('tagore.communication.index'))
            ->assertOk()
            ->assertSee('Delivery analytics')
            ->assertSee('Provider rate cards')
            ->assertSee('Messaging wallet and institution budgets');

        $principal = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($principal)->get(route('tagore.communication.index'))
            ->assertOk()
            ->assertSee('Delivery analytics')
            ->assertDontSee('Provider rate cards');
        $accounts = User::query()->where('email', 'accounts@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $accountsResponse = $this->actingAs($accounts)->get(route('tagore.communication.index'))
            ->assertOk()
            ->assertSee('Delivery analytics')
            ->assertDontSee('Provider rate cards');
        foreach (DB::table('tagore_institutions')->where('status', 'active')->pluck('display_name') as $institutionName) {
            $accountsResponse->assertSee($institutionName);
        }
    }

    public function test_campaign_creation_rejects_an_empty_audience(): void
    {
        [$owner, $institutionId] = $this->ownerAndInstitution();
        $response = $this->actingAs($owner)->post(route('tagore.communication.create'), [
            'institution_id' => $institutionId,
            'title' => 'Must not blast everyone',
            'channel' => 'email',
            'audience_json' => '{}',
            'message' => 'This should never be sent.',
        ]);

        $response->assertStatus(422);
        $this->assertDatabaseMissing('tagore_message_campaigns', ['title' => 'Must not blast everyone']);
    }
    public function test_hourly_reconciliation_rates_previously_unrated_successful_deliveries(): void
    {
        [$owner, $institutionId] = $this->ownerAndInstitution();
        [$campaignId, $deliveryId] = $this->campaignAndDelivery($institutionId, (int) $owner->id, 'email');        DB::table('tagore_communication_rate_cards')->insert([
            'institution_id' => null,
            'channel' => 'email',
            'provider' => 'smtp',
            'unit_rate' => 0.05,
            'currency' => 'INR',
            'effective_from' => now()->toDateString(),
            'status' => 'active',
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $costs = app(CommunicationCostService::class);
        $costs->record($institutionId, $campaignId, $deliveryId, 'email', 'Tagore test message', null, 1);
        $this->assertDatabaseHas('tagore_communication_cost_ledger', ['delivery_id' => $deliveryId, 'status' => 'unrated']);

        DB::table('tagore_communication_rate_cards')->insert([
            'institution_id' => $institutionId,
            'channel' => 'email',
            'provider' => 'smtp',
            'unit_rate' => 0.10,
            'currency' => 'INR',
            'effective_from' => now()->subDay()->toDateString(),
            'status' => 'active',
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('tagore:communication:reconcile-costs')->assertExitCode(0);
        $ledger = DB::table('tagore_communication_cost_ledger')->where('delivery_id', $deliveryId)->first();
        $this->assertNotNull($ledger);
        $this->assertSame('charged', $ledger->status);
        $this->assertEquals(0.10, (float) $ledger->amount);
    }
    public function test_email_campaign_records_provider_cost_once_after_successful_delivery(): void
    {
        Mail::fake();
        [$owner, $institutionId] = $this->ownerAndInstitution();
        $recipient = User::factory()->create([
            'name' => 'Communication Test Recipient',
            'email' => 'communication-recipient@tagore-demo.local',
            'school_id' => $owner->school_id,
            'usergroup_id' => 4,
        ]);
        DB::table('tagore_communication_rate_cards')->insert([
            'institution_id' => $institutionId,
            'channel' => 'email',
            'provider' => 'smtp',
            'unit_rate' => 0.10,
            'currency' => 'INR',
            'effective_from' => now()->toDateString(),
            'status' => 'active',
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $campaignId = DB::table('tagore_message_campaigns')->insertGetId([
            'institution_id' => $institutionId,
            'title' => 'Mail fake integration test',
            'channel' => 'email',
            'audience_json' => json_encode(['user_ids' => [$recipient->id]], JSON_THROW_ON_ERROR),
            'message' => 'A safe test notification',
            'status' => 'queued',
            'sent_count' => 0,
            'failed_count' => 0,
            'created_by' => $owner->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $service = app(CommunicationService::class);
        $first = $service->sendCampaign($campaignId);
        $second = $service->sendCampaign($campaignId);

        $this->assertSame(1, $first['sent']);
        $this->assertSame(0, $first['failed']);
        $this->assertSame(1, $second['sent']);
        $this->assertDatabaseHas('tagore_message_deliveries', ['campaign_id' => $campaignId, 'user_id' => $recipient->id, 'status' => 'sent']);
        $this->assertDatabaseCount('tagore_message_deliveries', 1);
        $this->assertDatabaseCount('tagore_communication_cost_ledger', 1);
        $ledger = DB::table('tagore_communication_cost_ledger')->where('campaign_id', $campaignId)->first();
        $this->assertNotNull($ledger);
        $this->assertEquals(0.10, (float) $ledger->amount);
        $this->assertSame('charged', $ledger->status);
    }
}