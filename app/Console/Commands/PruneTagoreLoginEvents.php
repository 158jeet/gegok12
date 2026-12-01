<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PruneTagoreLoginEvents extends Command
{
    protected $signature = 'tagore:login-events:prune {--days=180}';

    protected $description = 'Delete login analytics events beyond the approved retention window.';

    public function handle(): int
    {
        if (!Schema::hasTable('tagore_login_events')) {
            $this->info('Login analytics table is not installed; nothing to prune.');

            return self::SUCCESS;
        }

        $days = max(90, min(365, (int) $this->option('days')));
        $deleted = DB::table('tagore_login_events')
            ->where('login_at', '<', now()->subDays($days))
            ->delete();

        $this->info("Pruned {$deleted} login event(s) older than {$days} days.");

        return self::SUCCESS;
    }
}
