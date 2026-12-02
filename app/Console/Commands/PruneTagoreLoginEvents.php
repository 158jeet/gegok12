<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PruneTagoreLoginEvents extends Command
{
    protected $signature = 'tagore:login-events:prune {--days=180} {--failed-days=90}';

    protected $description = 'Delete successful and failed login analytics beyond their approved retention windows.';

    public function handle(): int
    {
        $days = max(90, min(365, (int) $this->option('days')));
        $failedDays = max(30, min(180, (int) $this->option('failed-days')));
        $deletedLogins = 0;
        $deletedAttempts = 0;

        if (Schema::hasTable('tagore_login_events')) {
            $deletedLogins = DB::table('tagore_login_events')
                ->where('login_at', '<', now()->subDays($days))
                ->delete();
        }
        if (Schema::hasTable('tagore_login_attempts')) {
            $deletedAttempts = DB::table('tagore_login_attempts')
                ->where('attempted_at', '<', now()->subDays($failedDays))
                ->delete();
        }

        $this->info("Pruned {$deletedLogins} successful login event(s) older than {$days} days and {$deletedAttempts} failed/lockout attempt(s) older than {$failedDays} days.");

        return self::SUCCESS;
    }
}
