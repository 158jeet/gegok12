<?php

namespace App\Services\Tagore;

use Illuminate\Support\Facades\DB;

class CommunicationCostService
{
    public function providerForChannel(string $channel): string
    {
        return match ($channel) {
            'email' => 'smtp',
            'sms', 'whatsapp' => 'twilio',
            'push' => 'firebase',
            default => 'unknown',
        };
    }

    public function unitsFor(string $channel, string $message, int $deviceCount = 1): int
    {
        if ($channel === 'push') {
            return max(1, $deviceCount);
        }

        if ($channel !== 'sms') {
            return 1;
        }

        $length = mb_strlen($message, 'UTF-8');
        $unicode = preg_match('/[^\x00-\x7F]/u', $message) === 1;

        // GSM basic messages use 160/153 septets; Unicode messages use 70/67 characters.
        if ($unicode) {
            return $length <= 70 ? 1 : (int) ceil($length / 67);
        }

        $extendedCharacters = ['^', '{', '}', '\\', '[', ']', '~', '|', '€'];
        $septets = $length;
        foreach ($extendedCharacters as $character) {
            $septets += substr_count($message, $character);
        }

        return $septets <= 160 ? 1 : (int) ceil($septets / 153);
    }

    public function record(
        int $institutionId,
        int $campaignId,
        int $deliveryId,
        string $channel,
        string $message,
        ?string $providerReference = null,
        int $units = 1
    ): void {
        $provider = $this->providerForChannel($channel);
        $delivery = DB::table('tagore_message_deliveries')->where('id', $deliveryId)->first(['sent_at', 'created_at', 'provider_reference']);
        if (!$delivery) {
            return;
        }

        $asOfDate = \Illuminate\Support\Carbon::parse($delivery->sent_at ?: $delivery->created_at)->toDateString();
        $deliveredAt = $delivery->sent_at ?: $delivery->created_at;
        $rateQuery = DB::table('tagore_communication_rate_cards')
            ->where('channel', $channel)
            ->where('provider', $provider)
            ->where('status', 'active')
            ->whereDate('effective_from', '<=', $asOfDate)
            ->where(function ($query) use ($asOfDate) {
                $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $asOfDate);
            });

        $rate = (clone $rateQuery)
            ->where('institution_id', $institutionId)
            ->orderByDesc('effective_from')
            ->first();

        if (!$rate) {
            $rate = (clone $rateQuery)
                ->whereNull('institution_id')
                ->orderByDesc('effective_from')
                ->first();
        }

        $units = max(1, $units);
        $unitRate = $rate ? (float) $rate->unit_rate : 0.0;
        $amount = round($unitRate * $units, 4);
        $values = [
            'rate_card_id' => $rate?->id,
            'provider' => $provider,
            'units' => $units,
            'unit_rate' => $unitRate,
            'amount' => $amount,
            'currency' => $rate->currency ?? 'INR',
            'provider_reference' => $providerReference ?? $delivery->provider_reference,
            'delivered_at' => $deliveredAt,
            'status' => $rate ? 'charged' : 'unrated',
            'updated_at' => now(),
        ];

        $existing = DB::table('tagore_communication_cost_ledger')->where('delivery_id', $deliveryId)->first();
        if ($existing) {
            if ($existing->status === 'unrated' && $rate) {
                DB::table('tagore_communication_cost_ledger')->where('id', $existing->id)->update($values);
            }

            return;
        }

        DB::table('tagore_communication_cost_ledger')->insertOrIgnore(array_merge($values, [
            'institution_id' => $institutionId,
            'campaign_id' => $campaignId,
            'delivery_id' => $deliveryId,
            'channel' => $channel,
            'created_at' => now(),
        ]));
    }
}