<?php

namespace App\Console\Commands;

use App\Services\Tagore\CommunicationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendTagoreCampaigns extends Command
{
    protected $signature = 'tagore:send-campaigns';
    protected $description = 'Deliver due Tagore communication campaigns and recover stale sends.';

    public function handle(CommunicationService $service): int
    {
        $campaigns = DB::table('tagore_message_campaigns')
            ->where(function ($query) {
                $query->where(function ($due) {
                    $due->whereIn('status', ['scheduled', 'queued'])
                        ->where(function ($schedule) {
                            $schedule->whereNull('scheduled_at')->orWhere('scheduled_at', '<=', now());
                        });
                })->orWhere(function ($partial) {
                    $partial->where('status', 'partial')->where('updated_at', '<', now()->subMinutes(15));
                })->orWhere(function ($stale) {
                    $stale->where('status', 'sending')->where('updated_at', '<', now()->subMinutes(15));
                });
            })            ->orderBy('id')
            ->limit(50)
            ->get();

        foreach ($campaigns as $campaign) {
            try {
                $result = $service->sendCampaign((int) $campaign->id);
                $this->line('#' . $campaign->id . ' sent=' . $result['sent'] . ' failed=' . $result['failed']);
            } catch (\Throwable $exception) {
                report($exception);
                $this->error('#' . $campaign->id . ' failed validation or delivery: ' . $exception->getMessage());
            }
        }

        return self::SUCCESS;
    }
}