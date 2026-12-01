<?php

namespace App\Console\Commands;

use App\Services\Tagore\OperationalAuditService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class GenerateTagoreOperationalAudits extends Command
{
    protected $signature = 'tagore:audits:generate {--date=} {--template=}';

    protected $description = 'Generate idempotent daily operational audit instances for active institution role assignments.';

    public function handle(OperationalAuditService $audits): int
    {
        $dateOption = $this->option('date');
        $scheduledFor = $dateOption
            ? Carbon::parse((string) $dateOption, config('app.timezone'))->startOfDay()
            : now()->startOfDay();

        $templatesQuery = DB::table('tagore_operational_audit_templates')
            ->where('status', 'active')
            ->where(function ($query) use ($scheduledFor) {
                $query->whereNull('effective_from')->orWhereDate('effective_from', '<=', $scheduledFor->toDateString());
            })
            ->where(function ($query) use ($scheduledFor) {
                $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $scheduledFor->toDateString());
            });

        if ($this->option('template')) {
            $templatesQuery->where('template_code', (string) $this->option('template'));
        }

        $templates = $templatesQuery->orderBy('id')->get();
        $institutions = DB::table('tagore_institutions')
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id']);

        if ($templates->isEmpty()) {
            $this->info('No active operational audit templates are effective for '.$scheduledFor->toDateString().'.');
            return self::SUCCESS;
        }

        $created = 0;
        $existing = 0;
        $skipped = 0;

        foreach ($templates as $template) {
            $schedule = json_decode((string) ($template->schedule_json ?? '{}'), true);
            $schedule = is_array($schedule) ? $schedule : [];

            if (!$this->cadenceMatches((string) $template->cadence, $schedule, $scheduledFor)) {
                continue;
            }

            $scopeType = strtoupper((string) $template->scope_type);
            if ($scopeType !== 'INSTITUTION') {
                $this->warn('Skipped '.$template->template_code.': scheduled generation currently requires an institution-scoped template.');
                $skipped++;
                continue;
            }

            $dueTime = (string) ($schedule['due_time'] ?? '17:00');
            if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $dueTime)) {
                $this->warn('Skipped '.$template->template_code.': invalid schedule_json.due_time.');
                $skipped++;
                continue;
            }
            $dueAt = $scheduledFor->copy()->setTimeFromTimeString($dueTime);

            $targets = $template->institution_id === null
                ? $institutions
                : $institutions->where('id', (int) $template->institution_id);

            foreach ($targets as $institution) {
                $institutionId = (int) $institution->id;
                $roleCode = strtoupper((string) $template->role_code);
                $assignments = DB::table('tagore_user_roles as ur')
                    ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                    ->join('users as u', 'u.id', '=', 'ur.user_id')
                    ->where('r.code', $roleCode)
                    ->where('ur.status', 'active')
                    ->whereNull('u.deleted_at')
                    ->where(function ($query) use ($scheduledFor) {
                        $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', $scheduledFor->toDateString());
                    })
                    ->where(function ($query) use ($scheduledFor) {
                        $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', $scheduledFor->toDateString());
                    });

                if ($roleCode === 'OWNER') {
                    $assignments->where(fn ($query) => $query->whereNull('ur.institution_id')->orWhere('ur.institution_id', $institutionId));
                } else {
                    $assignments->where('ur.institution_id', $institutionId);
                }

                foreach ($assignments->distinct()->pluck('ur.user_id') as $assigneeId) {
                    $assigneeId = (int) $assigneeId;
                    $key = hash('sha256', implode('|', [
                        (int) $template->id,
                        (int) $template->version,
                        $institutionId,
                        $assigneeId,
                        $roleCode,
                        'INSTITUTION',
                        $institutionId,
                        $scheduledFor->toDateString(),
                    ]));
                    $alreadyExists = DB::table('tagore_operational_audit_instances')
                        ->where('idempotency_key', $key)
                        ->exists();

                    try {
                        $audits->generateInstance(
                            (int) $template->id,
                            $institutionId,
                            $assigneeId,
                            $roleCode,
                            'INSTITUTION',
                            $institutionId,
                            $scheduledFor,
                            $dueAt,
                            [
                                'title' => $template->title,
                                'generated_by' => 'tagore:audits:generate',
                                'scheduled_for' => $scheduledFor->toDateString(),
                            ]
                        );
                        $alreadyExists ? $existing++ : $created++;
                    } catch (InvalidArgumentException $exception) {
                        $this->warn('Skipped '.$template->template_code.' for user '.$assigneeId.': '.$exception->getMessage());
                        $skipped++;
                    }
                }
            }
        }

        $this->info("Operational audits: {$created} created, {$existing} already present, {$skipped} skipped.");
        return self::SUCCESS;
    }

    private function cadenceMatches(string $cadence, array $schedule, Carbon $date): bool
    {
        $weekdays = $schedule['days_of_week'] ?? [1];
        $monthDays = $schedule['days_of_month'] ?? [$schedule['day_of_month'] ?? 1];
        $weekdays = is_array($weekdays) ? $weekdays : [$weekdays];
        $monthDays = is_array($monthDays) ? $monthDays : [$monthDays];

        return match (strtolower($cadence)) {
            'daily' => true,
            'weekly' => in_array($date->dayOfWeekIso, array_map('intval', $weekdays), true),
            'monthly' => in_array($date->day, array_map('intval', $monthDays), true),
            default => false,
        };
    }
}
