<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class VerifyTagoreOperationalAudits extends Command
{
    protected $signature = 'tagore:audits:verify-deployment {--date=}';

    protected $description = 'Fail deployment unless daily audit instances cover every active role assignment and applicable system template.';

    public function handle(): int
    {
        $date = $this->option('date')
            ? Carbon::parse((string) $this->option('date'), config('app.timezone'))->toDateString()
            : now()->toDateString();

        $institutions = DB::table('tagore_institutions')
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id']);

        if ($institutions->isEmpty()) {
            $this->error('No active institutions exist; daily operational audit coverage cannot be verified.');
            return self::FAILURE;
        }

        $templates = DB::table('tagore_operational_audit_templates')
            ->where('status', 'active')
            ->where('cadence', 'daily')
            ->where(function ($query) use ($date) {
                $query->whereNull('effective_from')->orWhereDate('effective_from', '<=', $date);
            })
            ->where(function ($query) use ($date) {
                $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $date);
            })
            ->orderBy('id')
            ->get();

        if ($templates->isEmpty()) {
            $this->error('No effective daily operational audit templates exist.');
            return self::FAILURE;
        }

        $missing = [];
        $expected = 0;
        foreach ($institutions as $institution) {
            $institutionId = (int) $institution->id;
            foreach ($templates as $template) {
                if ($template->institution_id !== null && (int) $template->institution_id !== $institutionId) {
                    continue;
                }

                $scopeType = strtoupper(trim((string) $template->scope_type));
                $scopeIds = $this->applicableScopeIds($scopeType, $institutionId);
                if ($scopeIds === []) {
                    continue;
                }

                $assignments = DB::table('tagore_user_roles as ur')
                    ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                    ->join('users as u', 'u.id', '=', 'ur.user_id')
                    ->where('r.code', strtoupper((string) $template->role_code))
                    ->where('ur.status', 'active')
                    ->where('u.status', 'active')
                    ->whereNull('u.deleted_at')
                    ->where(function ($query) use ($date) {
                        $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', $date);
                    })
                    ->where(function ($query) use ($date) {
                        $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', $date);
                    });

                if (strtoupper((string) $template->role_code) === 'OWNER') {
                    $assignments->where(fn ($query) => $query->whereNull('ur.institution_id')->orWhere('ur.institution_id', $institutionId));
                } else {
                    $assignments->where('ur.institution_id', $institutionId);
                }

                foreach ($assignments->distinct()->get(['ur.user_id']) as $assignment) {
                    foreach ($scopeIds as $scopeId) {
                        $expected++;
                        $exists = DB::table('tagore_operational_audit_instances')
                            ->whereDate('scheduled_for', $date)
                            ->where('institution_id', $institutionId)
                            ->where('template_id', $template->id)
                            ->where('template_code', $template->template_code)
                            ->where('assigned_role_code', strtoupper((string) $template->role_code))
                            ->where('scope_type', $scopeType)
                            ->where('scope_id', $scopeId)
                            ->where('assignee_user_id', $assignment->user_id)
                            ->exists();

                        if (!$exists) {
                            $missing[] = $institutionId.'/'.$template->template_code.'/user-'.$assignment->user_id.'/'.$scopeType.'-'.$scopeId;
                        }
                    }
                }
            }
        }

        $total = DB::table('tagore_operational_audit_instances')
            ->whereDate('scheduled_for', $date)
            ->count();

        if ($total === 0 || $expected === 0) {
            $this->error("No usable daily audit coverage was generated for {$date} (instances: {$total}, expected assignments/scopes: {$expected}).");
            return self::FAILURE;
        }

        if ($missing !== []) {
            $this->error('Daily audit coverage is missing for: '.implode('; ', $missing));
            return self::FAILURE;
        }

        $this->info("Verified {$total} operational audit instance(s) for {$date}; all {$expected} active assignment/scope combinations across effective daily templates are covered.");
        return self::SUCCESS;
    }

    private function applicableScopeIds(string $scopeType, int $institutionId): array
    {
        return match ($scopeType) {
            'INSTITUTION' => [$institutionId],
            'HOSTEL' => DB::table('tagore_hostel_rooms')->where('institution_id', $institutionId)->where('status', 'active')->exists()
                ? [$institutionId] : [],
            'DEPARTMENT' => DB::table('tagore_departments')->where('institution_id', $institutionId)->where('status', 'active')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'CLASS' => DB::table('standards_link as sl')
                ->join('tagore_institutions as ti', 'ti.school_id', '=', 'sl.school_id')
                ->where('ti.id', $institutionId)->where('sl.status', 1)->whereNull('sl.deleted_at')
                ->orderBy('sl.id')->pluck('sl.id')->map(fn ($id) => (int) $id)->all(),
            'SECTION' => DB::table('tagore_academic_sections')->where('institution_id', $institutionId)->where('status', 'active')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'ROOM' => DB::table('tagore_hostel_rooms')->where('institution_id', $institutionId)->where('status', 'active')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'TRANSPORT' => DB::table('tagore_transport_routes')->where('institution_id', $institutionId)->where('status', 'active')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(),
            'VEHICLE' => DB::table('tagore_transport_vehicles')->where('institution_id', $institutionId)->where('status', 'active')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all(),
            default => [],
        };
    }
}
