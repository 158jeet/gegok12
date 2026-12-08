<?php

namespace App\\Console\\Commands;

use Carbon\\Carbon;
use Illuminate\\Console\\Command;
use Illuminate\\Support\\Facades\\DB;

class VerifyTagoreOperationalAudits extends Command
{
    protected $signature = 'tagore:audits:verify-deployment {--date=}';

    protected $description = 'Fail deployment unless daily audit instances exist for every active Owner and Principal assignment.';

    public function handle(): int
    {
        $date = $this->option('date')
            ? Carbon::parse((string) $this->option('date'), config('app.timezone'))->toDateString()
            : now()->toDateString();

        $institutions = DB::table('tagore_institutions')
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'display_name']);

        if ($institutions->isEmpty()) {
            $this->error('No active institutions exist; daily operational audit coverage cannot be verified.');
            return self::FAILURE;
        }

        $total = DB::table('tagore_operational_audit_instances')
            ->whereDate('scheduled_for', $date)
            ->count();

        if ($total === 0) {
            $this->error("No operational audit instances were generated for {$date}.");
            return self::FAILURE;
        }

        $missing = [];
        foreach ($institutions as $institution) {
            $institutionId = (int) $institution->id;
            foreach ([
                ['OWNER', 'OWNER_DAILY', true],
                ['PRINCIPAL', 'PRINCIPAL_DAILY', false],
            ] as [$roleCode, $templateCode, $groupWide]) {
                $assignments = DB::table('tagore_user_roles as ur')
                    ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                    ->join('users as u', 'u.id', '=', 'ur.user_id')
                    ->where('r.code', $roleCode)
                    ->where('ur.status', 'active')
                    ->where('u.status', 'active')
                    ->whereNull('u.deleted_at')
                    ->where(function ($query) use ($date) {
                        $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', $date);
                    })
                    ->where(function ($query) use ($date) {
                        $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', $date);
                    });

                if ($groupWide) {
                    $assignments->where(fn ($query) => $query->whereNull('ur.institution_id')->orWhere('ur.institution_id', $institutionId));
                } else {
                    $assignments->where('ur.institution_id', $institutionId);
                }

                if (!$assignments->exists()) {
                    continue;
                }

                $instanceExists = DB::table('tagore_operational_audit_instances')
                    ->whereDate('scheduled_for', $date)
                    ->where('institution_id', $institutionId)
                    ->where('assigned_role_code', $roleCode)
                    ->where('template_code', $templateCode)
                    ->exists();

                if (!$instanceExists) {
                    $missing[] = $institution->display_name.' ('.$roleCode.')';
                }
            }
        }

        if ($missing !== []) {
            $this->error('Daily audit coverage is missing for: '.implode('; ', $missing));
            return self::FAILURE;
        }

        $this->info("Verified {$total} operational audit instance(s) for {$date}; active Owner/Principal assignments are covered across {$institutions->count()} institution(s).");
        return self::SUCCESS;
    }
}
