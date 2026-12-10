<?php

namespace App\Services\Tagore;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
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

        $template = null;
        if ($campaign->template_id) {
            $template = DB::table('tagore_communication_templates')->where('id', $campaign->template_id)->first();
            $expectedProvider = match ($campaign->channel) {
                'email' => 'smtp',
                'sms', 'whatsapp' => 'twilio',
                'push' => 'firebase',
                default => null,
            };
            $templateValid = $template
                && $template->status === 'approved'
                && $template->channel === $campaign->channel
                && $template->provider === $expectedProvider
                && ($template->institution_id === null || (int) $template->institution_id === (int) $campaign->institution_id)
                && hash_equals((string) ($campaign->template_fingerprint ?? ''), CommunicationTemplateFingerprint::calculate($template))
                && hash_equals(hash('sha256', (string) $template->body), hash('sha256', (string) $campaign->message));
            if (!$templateValid) {
                DB::table('tagore_message_campaigns')->where('id', $campaignId)->update(['status' => 'failed', 'updated_at' => now()]);
                throw ValidationException::withMessages(['template' => 'The approved template changed, was disabled or is outside this institution. Create a new campaign from a currently approved template.']);
            }
        } elseif (in_array($campaign->channel, ['sms', 'whatsapp'], true)) {
            DB::table('tagore_message_campaigns')->where('id', $campaignId)->update(['status' => 'failed', 'updated_at' => now()]);
            throw ValidationException::withMessages(['template' => 'SMS and WhatsApp sends require an approved registered template.']);
        }

        if ($campaign->channel === 'sms' && $template && (
            preg_match('/^\\d{10,25}$/', (string) $template->dlt_entity_id) !== 1
            || preg_match('/^\\d{10,25}$/', (string) $template->dlt_template_id) !== 1
            || preg_match('/^[A-Z0-9]{6}$/', (string) $template->sender_id) !== 1
        )) {
            DB::table('tagore_message_campaigns')->where('id', $campaignId)->update(['status' => 'failed', 'updated_at' => now()]);
            throw ValidationException::withMessages(['template' => 'The SMS template is missing its DLT entity, DLT template or sender ID.']);
        }
        if ($campaign->channel === 'whatsapp' && $template && preg_match('/^HX[A-Za-z0-9]{32}$/', (string) $template->provider_template_id) !== 1) {
            DB::table('tagore_message_campaigns')->where('id', $campaignId)->update(['status' => 'failed', 'updated_at' => now()]);
            throw ValidationException::withMessages(['template' => 'The WhatsApp template is missing its provider Content SID.']);
        }

        $institutionName = (string) DB::table('tagore_institutions')->where('id', $campaign->institution_id)->value('display_name');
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
        $users = $query->get(['id', 'name', 'email', 'mobile_no']);

        $sent = 0;
        $failed = 0;
        $suppressed = 0;
        $requiresMarketingConsent = ($campaign->message_type ?? 'transactional') === 'marketing';
        foreach ($users as $user) {
            $destination = $this->destination($campaign->channel, $user);
            $delivery = DB::table('tagore_message_deliveries')
                ->where('campaign_id', $campaignId)
                ->where('user_id', $user->id)
                ->where('channel', $campaign->channel)
                ->first();

            if ($delivery && in_array($delivery->status, ['sent', 'delivered', 'read'], true)) {
                $sent++;
                continue;
            }

            $hasConsent = !$requiresMarketingConsent || DB::table('tagore_communication_preferences')
                ->where('institution_id', $campaign->institution_id)
                ->where('user_id', $user->id)
                ->where('channel', $campaign->channel)
                ->where('purpose', 'marketing')
                ->where('status', 'opted_in')
                ->exists();

            if (!$hasConsent) {
                $attributes = [
                    'status' => 'suppressed',
                    'error' => 'No explicit marketing opt-in exists for this institution and channel.',
                    'updated_at' => now(),
                ];
                if ($delivery) {
                    DB::table('tagore_message_deliveries')->where('id', $delivery->id)->update($attributes);
                } else {
                    DB::table('tagore_message_deliveries')->insert($attributes + [
                        'campaign_id' => $campaignId,
                        'user_id' => $user->id,
                        'channel' => $campaign->channel,
                        'destination' => $destination,
                        'created_at' => now(),
                    ]);
                }
                $suppressed++;
                continue;
            }

            if ($delivery && $delivery->status === 'suppressed') {
                DB::table('tagore_message_deliveries')->where('id', $delivery->id)->update([
                    'status' => 'queued', 'error' => null, 'updated_at' => now(),
                ]);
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
            DB::table('tagore_message_deliveries')->where('id', $deliveryId)->increment('attempt_count', 1, [
                'last_attempt_at' => now(), 'updated_at' => now(),
            ]);

            try {
                $rendered = $this->renderMessage((string) $campaign->message, $user, $institutionName);
                $message = $rendered['body'];
                $result = $this->deliver($campaign->channel, $user, $template?->subject ?: $campaign->title, $message, $template, $rendered['variables']);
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
                $this->recordInboxNotification(
                    (int) $deliveryId,
                    (int) $user->id,
                    (int) $campaign->id,
                    (string) $campaign->channel,
                    (string) ($template?->subject ?: $campaign->title),
                    $message
                );

                try {
                    $this->costs->record(
                        (int) $campaign->institution_id,
                        (int) $campaign->id,
                        (int) $deliveryId,
                        (string) $campaign->channel,
                        $message,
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
            'status' => $failed ? 'partial' : (($sent === 0 && $suppressed > 0) ? 'suppressed' : 'sent'),
            'sent_count' => $sent,
            'failed_count' => $failed,
            'suppressed_count' => $suppressed,
            'updated_at' => now(),
        ]);

        if ($failed > 0) {
            throw new \RuntimeException('One or more recipients failed. The queue will retry failed deliveries using the configured backoff policy.');
        }

        return compact('sent', 'failed', 'suppressed');
    }

    private function recordInboxNotification(int $deliveryId, int $userId, int $campaignId, string $channel, string $title, string $message): void
    {
        try {
            DB::transaction(function () use ($deliveryId, $userId, $campaignId, $channel, $title, $message): void {
                if (DB::table('tagore_communication_inbox_links')->where('delivery_id', $deliveryId)->exists()) {
                    return;
                }
                $notificationId = (string) Str::uuid();
                DB::table('notifications')->insert([
                    'id' => $notificationId,
                    'type' => \App\Notifications\NewMessageNotification::class,
                    'notifiable_type' => \App\Models\User::class,
                    'notifiable_id' => $userId,
                    'data' => json_encode(['data' => [
                        'title' => $title,
                        'message' => $message,
                        'channel' => $channel,
                        'campaign_id' => $campaignId,
                        'delivery_id' => $deliveryId,
                    ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'read_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                DB::table('tagore_communication_inbox_links')->insert([
                    'delivery_id' => $deliveryId,
                    'notification_id' => $notificationId,
                    'user_id' => $userId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
        } catch (\Throwable $exception) {
            Log::warning('Communication was sent but its in-app inbox copy could not be stored.', [
                'campaign_id' => $campaignId,
                'delivery_id' => $deliveryId,
                'user_id' => $userId,
                'exception' => $exception->getMessage(),
            ]);
        }
    }

    private function destination(string $channel, $user): ?string
    {
        return match ($channel) {
            'email' => $user->email,
            'sms', 'whatsapp' => $user->mobile_no,
            'push' => 'device-token',
            default => null,
        };
    }

    private function deliver(string $channel, $user, string $title, string $message, ?object $template = null, array $templateVariables = []): array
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

        if ($channel === 'sms') {
            if (!$user->mobile_no) {
                throw new \RuntimeException('Recipient has no phone number.');
            }
            $sid = config('services.twilio.sid');
            $token = config('services.twilio.token');
            if (!$sid || !$token) {
                throw new \RuntimeException('Twilio credentials are not configured.');
            }
            $from = config('services.twilio.sms_from');
            if (!$from) {
                throw new \RuntimeException('Twilio sender is not configured.');
            }
            $phone = $this->normalizePhone((string) $user->mobile_no);
            $to = $phone;
            $sentMessage = (new TwilioClient($sid, $token))->messages->create($to, ['from' => $from, 'body' => $message, 'statusCallback' => route('tagore.communication.twilio.status')]);
            return [
                'provider_reference' => $sentMessage->sid ?? null,
                'units' => $this->costs->unitsFor('sms', $message),
            ];
        }

        if ($channel === 'whatsapp') {
            if (!$user->mobile_no || !$template?->provider_template_id) {
                throw new \RuntimeException('Recipient phone and an approved WhatsApp Content SID are required.');
            }
            $sid = config('services.twilio.sid');
            $token = config('services.twilio.token');
            $from = config('services.twilio.whatsapp_from');
            if (!$sid || !$token || !$from) {
                throw new \RuntimeException('Twilio WhatsApp credentials and sender are not configured.');
            }
            $phone = $this->normalizePhone((string) $user->mobile_no);
            $parameters = ['from' => $from, 'contentSid' => $template->provider_template_id, 'statusCallback' => route('tagore.communication.twilio.status')];
            if ($templateVariables !== []) {
                $parameters['contentVariables'] = json_encode($templateVariables, JSON_UNESCAPED_UNICODE);
            }
            $sentMessage = (new TwilioClient($sid, $token))->messages->create('whatsapp:' . $phone, $parameters);

            return [
                'provider_reference' => $sentMessage->sid ?? null,
                'units' => $this->costs->unitsFor('whatsapp', $message),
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
    private function renderMessage(string $message, $user, string $institutionName): array
    {
        $name = trim((string) ($user->name ?? ''));
        $nameParts = preg_split('/\s+/', $name) ?: [];
        $values = [
            'name' => $name,
            'first_name' => $nameParts[0] ?? '',
            'institution' => $institutionName,
        ];

        preg_match_all('/{{\s*([a-z_]+)\s*}}/', $message, $matches);
        $templateVariables = [];
        foreach (array_values($matches[1] ?? []) as $index => $key) {
            $templateVariables[(string) ($index + 1)] = $values[$key] ?? '';
        }

        $rendered = preg_replace_callback('/{{\s*([a-z_]+)\s*}}/', function (array $match) use ($values) {
            return $values[$match[1]] ?? '';
        }, $message);

        return [
            'body' => $rendered ?? $message,
            'variables' => $templateVariables,
        ];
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