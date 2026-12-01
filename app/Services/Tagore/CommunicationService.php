<?php

namespace App\Services\Tagore;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Twilio\Rest\Client as TwilioClient;

class CommunicationService
{
    public function __construct(private CommunicationCostService $costs)
    {
    }

    public function sendCampaign(int $campaignId): array
    {
        $campaign = DB::transaction(function () use ($campaignId) {
            $campaign = DB::table('tagore_message_campaigns')->where('id', $campaignId)->lockForUpdate()->first();
            if (!$campaign) {
                throw ValidationException::withMessages(['campaign' => 'Campaign not found.']);
            }

            $staleSending = $campaign->status === 'sending'
                && $campaign->updated_at
                && strtotime((string) $campaign->updated_at) < now()->subMinutes(15)->timestamp;
            if ($campaign->status === 'sent' || ($campaign->status === 'sending' && !$staleSending)) {
                return null;
            }
            if (!in_array($campaign->status, ['queued', 'scheduled', 'partial', 'sending'], true)) {
                return null;
            }

            DB::table('tagore_message_campaigns')->where('id', $campaignId)->update([
                'status' => 'sending',
                'updated_at' => now(),
            ]);

            return DB::table('tagore_message_campaigns')->where('id', $campaignId)->first();
        });

        if (!$campaign) {
            $current = DB::table('tagore_message_campaigns')->where('id', $campaignId)->first();
            return ['sent' => (int) ($current->sent_count ?? 0), 'failed' => (int) ($current->failed_count ?? 0)];
        }

        $audience = json_decode((string) $campaign->audience_json, true);
        if (!is_array($audience) || (empty($audience['user_ids']) && empty($audience['usergroup_ids']))) {
            DB::table('tagore_message_campaigns')->where('id', $campaignId)->update(['status' => 'failed', 'updated_at' => now()]);
            throw ValidationException::withMessages(['audience' => 'Campaign requires explicit recipient IDs or user groups.']);
        }
        $schoolId = DB::table('tagore_institutions')->where('id', $campaign->institution_id)->value('school_id');
        $query = DB::table('users')->whereNull('deleted_at')->where('school_id', $schoolId);
        if (!empty($audience['user_ids'])) {
            $query->whereIn('id', array_map('intval', (array) $audience['user_ids']));
        }
        if (!empty($audience['school_ids'])) {
            $query->whereIn('school_id', array_map('intval', (array) $audience['school_ids']));
        }
        if (!empty($audience['usergroup_ids'])) {
            $query->whereIn('usergroup_id', array_map('intval', (array) $audience['usergroup_ids']));
        }
        $users = $query->get(['id', 'name', 'email', 'phone']);

        $sent = 0;
        $failed = 0;
        foreach ($users as $user) {
            $destination = $this->destination($campaign->channel, $user);
            $delivery = DB::table('tagore_message_deliveries')
                ->where('campaign_id', $campaignId)
                ->where('user_id', $user->id)
                ->where('channel', $campaign->channel)
                ->first();

            if ($delivery && $delivery->status === 'sent') {
                $sent++;
                continue;
            }

            $deliveryId = $delivery?->id ?: DB::table('tagore_message_deliveries')->insertGetId([
                'campaign_id' => $campaignId,
                'user_id' => $user->id,
                'channel' => $campaign->channel,
                'destination' => $destination,
                'status' => 'queued',
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            try {
                $result = $this->deliver($campaign->channel, $user, $campaign->title, $campaign->message);
                $providerReference = $result['provider_reference'] ?? null;
                $units = max(1, (int) ($result['units'] ?? 1));
                DB::table('tagore_message_deliveries')->where('id', $deliveryId)->update([
                    'status' => 'sent',
                    'sent_at' => now(),
                    'provider_reference' => $providerReference,
                    'units' => $units,
                    'updated_at' => now(),
                    'error' => null,
                ]);
                $sent++;

                try {
                    $this->costs->record(
                        (int) $campaign->institution_id,
                        (int) $campaign->id,
                        (int) $deliveryId,
                        (string) $campaign->channel,
                        (string) $campaign->message,
                        $providerReference,
                        $units
                    );
                } catch (\Throwable $costException) {
                    Log::warning('Communication delivery succeeded but cost ledger recording failed.', [
                        'campaign_id' => $campaignId,
                        'delivery_id' => $deliveryId,
                        'exception' => $costException->getMessage(),
                    ]);
                }
            } catch (\Throwable $exception) {
                DB::table('tagore_message_deliveries')->where('id', $deliveryId)->update([
                    'status' => 'failed',
                    'error' => substr($exception->getMessage(), 0, 4000),
                    'updated_at' => now(),
                ]);
                $failed++;
            }
        }

        DB::table('tagore_message_campaigns')->where('id', $campaignId)->update([
            'status' => $failed ? 'partial' : 'sent',
            'sent_count' => $sent,
            'failed_count' => $failed,
            'updated_at' => now(),
        ]);

        return compact('sent', 'failed');
    }

    private function destination(string $channel, $user): ?string
    {
        return match ($channel) {
            'email' => $user->email,
            'sms', 'whatsapp' => $user->phone,
            'push' => 'device-token',
            default => null,
        };
    }

    private function deliver(string $channel, $user, string $title, string $message): array
    {
        if ($channel === 'email') {
            if (!$user->email) {
                throw new \RuntimeException('Recipient has no email address.');
            }
            Mail::raw($message, function ($mail) use ($user, $title) {
                $mail->to($user->email, $user->name)->subject($title);
            });
            return ['provider_reference' => null, 'units' => 1];
        }

        if ($channel === 'sms' || $channel === 'whatsapp') {
            if (!$user->phone) {
                throw new \RuntimeException('Recipient has no phone number.');
            }
            $sid = config('services.twilio.sid');
            $token = config('services.twilio.token');
            if (!$sid || !$token) {
                throw new \RuntimeException('Twilio credentials are not configured.');
            }
            $from = $channel === 'whatsapp' ? config('services.twilio.whatsapp_from') : config('services.twilio.sms_from');
            if (!$from) {
                throw new \RuntimeException('Twilio sender is not configured.');
            }
            $phone = $this->normalizePhone((string) $user->phone);
            $to = $channel === 'whatsapp' ? 'whatsapp:' . $phone : $phone;
            $sentMessage = (new TwilioClient($sid, $token))->messages->create($to, ['from' => $from, 'body' => $message]);
            return [
                'provider_reference' => $sentMessage->sid ?? null,
                'units' => $this->costs->unitsFor($channel, $message),
            ];
        }

        if ($channel === 'push') {
            $tokens = DB::table('tagore_user_devices')->where('user_id', $user->id)->pluck('token')->all();
            if (!$tokens) {
                throw new \RuntimeException('Recipient has no registered push device.');
            }
            $messaging = app('firebase.messaging');
            $references = [];
            foreach ($tokens as $token) {
                $references[] = $messaging->send(\Kreait\Firebase\Messaging\CloudMessage::withTarget('token', $token)->withNotification(['title' => $title, 'body' => $message]));
            }
            return [
                'provider_reference' => implode(',', array_slice($references, 0, 5)),
                'units' => $this->costs->unitsFor($channel, $message, count($tokens)),
            ];
        }

        throw new \RuntimeException('Unsupported communication channel.');
    }
    private function normalizePhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', trim($phone)) ?? '';
        if (str_starts_with($digits, '00')) {
            $digits = substr($digits, 2);
        }
        if (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }
        if (strlen($digits) === 10) {
            $digits = '91' . $digits;
        }
        if (strlen($digits) < 8 || strlen($digits) > 15) {
            throw new \RuntimeException('Recipient phone number must be a valid international number or a 10-digit Indian number.');
        }

        return '+' . $digits;
    }}