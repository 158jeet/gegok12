<?php

namespace App\Jobs\Tagore;

use App\Services\Tagore\CommunicationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProcessCommunicationCampaign implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 4;
    public int $timeout = 110;
    public int $uniqueFor = 3600;

    public function __construct(public readonly int $campaignId)
    {
        $this->onQueue('default');
    }

    public function uniqueId(): string
    {
        return 'tagore-communication-campaign-' . $this->campaignId;
    }

    public function backoff(): array
    {
        return [30, 120, 300];
    }

    public function handle(CommunicationService $service): void
    {
        $campaign = DB::table('tagore_message_campaigns')->where('id', $this->campaignId)->first();
        if (!$campaign || in_array($campaign->status, ['sent', 'failed', 'suppressed'], true)) {
            return;
        }

        $service->sendCampaign($this->campaignId);
    }

    public function failed(\Throwable $exception): void
    {
        $campaign = DB::table('tagore_message_campaigns')->where('id', $this->campaignId)->first();
        if ($campaign && !in_array($campaign->status, ['sent', 'suppressed'], true)) {
            DB::table('tagore_message_campaigns')->where('id', $this->campaignId)->update([
                'status' => (int) ($campaign->sent_count ?? 0) > 0 ? 'partial' : 'failed',
                'updated_at' => now(),
            ]);
        }

        Log::error('Tagore communication campaign job exhausted retries.', [
            'campaign_id' => $this->campaignId,
            'exception' => $exception->getMessage(),
        ]);
    }
}
