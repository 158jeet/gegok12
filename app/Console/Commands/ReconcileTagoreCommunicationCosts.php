<?php

namespace App\Console\Commands;

use App\Services\Tagore\CommunicationCostService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ReconcileTagoreCommunicationCosts extends Command
{
    protected $signature = 'tagore:communication:reconcile-costs {--limit=500}';
    protected $description = 'Backfill missing and previously unrated costs for successful communication deliveries.';

    public function handle(CommunicationCostService $costs): int
    {
        $limit = max(1, min(5000, (int) $this->option('limit')));
        $deviceCounts = DB::table('tagore_user_devices')
            ->select('user_id')
            ->selectRaw('COUNT(*) as device_count')
            ->groupBy('user_id');

        $deliveries = DB::table('tagore_message_deliveries as d')
            ->join('tagore_message_campaigns as c', 'c.id', '=', 'd.campaign_id')
            ->leftJoin('tagore_communication_cost_ledger as l', 'l.delivery_id', '=', 'd.id')
            ->leftJoinSub($deviceCounts, 'device_counts', function ($join) {
                $join->on('device_counts.user_id', '=', 'd.user_id');
            })
            ->where('d.status', 'sent')
            ->where(function ($query) {
                $query->whereNull('l.id')->orWhere('l.status', 'unrated');
            })
            ->orderBy('d.id')
            ->limit($limit)
            ->get([
                'd.id as delivery_id',
                'd.channel',
                'd.provider_reference',
                'd.units',
                'c.id as campaign_id',
                'c.institution_id',
                'c.message',
                'device_counts.device_count',
            ]);

        foreach ($deliveries as $delivery) {
            $units = (int) ($delivery->units ?? 0);
            if ($units < 1) {
                $units = $costs->unitsFor((string) $delivery->channel, (string) $delivery->message, (int) ($delivery->device_count ?? 0));
            }
            $costs->record(
                (int) $delivery->institution_id,
                (int) $delivery->campaign_id,
                (int) $delivery->delivery_id,
                (string) $delivery->channel,
                (string) $delivery->message,
                $delivery->provider_reference,
                $units
            );
        }

        $this->info('Processed ' . $deliveries->count() . ' successful deliveries for cost reconciliation.');

        return self::SUCCESS;
    }
}