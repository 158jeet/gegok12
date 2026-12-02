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

    protected $description = 'Generate idempotent daily operational audits across institution, department, hostel, room, transport and vehicle scopes.';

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

            $scopeType = strtoupper(trim((string) $template->scope_type));
            if (!in_array($scopeType, ['INSTITUTION', 'DEPARTMENT', 'HOSTEL', 'ROOM', 'CLASS', 'SECTION', 'TRANSPORT', 'VEHICLE'], true)) {
                $this->warn('Skipped '.$template->template_code.': unsupported scheduled scope '.$scopeType.'.');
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

            $institutionTargets = $template->institution_id === null
                ? $institutions
                : $institutions->where('id', (int) $template->institution_id);

            foreach ($institutionTargets as $institution) {
                $institutionId = (int) $institution->id;
                $scopeTargets = $this->scopeTargets($scopeType, $institutionId);
                if ($scopeTargets === []) {
                    if ($scopeType !== 'INSTITUTION') {
                        $this->warn('No active '.$scopeType.' scope exists for institution '.$institutionId.'; skipped '.$template->template_code.'.');
                    }
                    $skipped++;
                    continue;
                }

                $roleCode = strtoupper((string) $template->role_code);
                $assignments = DB::table('tagore_user_roles as ur')
                    ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                    ->join('users as u', 'u.id', '=', 'ur.user_id')
                    ->where('r.code', $roleCode)
                    ->where('ur.status', 'active')
                    ->where('u.status', 'active')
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

                $assigneeIds = $assignments->distinct()->pluck('ur.user_id');
                foreach ($scopeTargets as $scopeTarget) {
                    $scopeId = (int) $scopeTarget['id'];
                    foreach ($assigneeIds as $assigneeId) {
                        $assigneeId = (int) $assigneeId;
                        $key = hash('sha256', implode('|', [
                            (int) $template->id,
                            (int) $template->version,
                            $institutionId,
                            $assigneeId,
                            $roleCode,
                            $scopeType,
                            $scopeId,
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
                                $scopeType,
                                $scopeId,
                                $scheduledFor,
                                $dueAt,
                                [
                                    'title' => $template->title,
                                    'scope_label' => (string) $scopeTarget['label'],
                                    'generated_by' => 'tagore:audits:generate',
                                    'scheduled_for' => $scheduledFor->toDateString(),
                                ]
                            );
                            $alreadyExists ? $existing++ : $created++;
                        } catch (InvalidArgumentException $exception) {
                            $this->warn('Skipped '.$template->template_code.' for user '.$assigneeId.' / scope '.$scopeId.': '.$exception->getMessage());
                            $skipped++;
                        }
                    }
                }
            }
        }

        $this->info("Operational audits: {$created} created, {$existing} already present, {$skipped} skipped.");
        return self::SUCCESS;
    }

    private function scopeTargets(string $scopeType, int $institutionId): array
    {
        return match ($scopeType) {
            'INSTITUTION' => [['id' => $institutionId, 'label' => 'Institution']],
            'HOSTEL' => DB::table('tagore_hostel_rooms')
                ->where('institution_id', $institutionId)
                ->where('status', 'active')
                ->exists() ? [['id' => $institutionId, 'label' => 'Hostel operations']] : [],
            'DEPARTMENT' => DB::table('tagore_departments')
                ->where('institution_id', $institutionId)
                ->where('status', 'active')
                ->orderBy('id')
                ->get(['id', 'name'])
                ->map(fn ($row) => ['id' => (int) $row->id, 'label' => (string) $row->name])
                ->all(),
            'CLASS' => DB::table('standards_link as sl')
                ->join('tagore_institutions as ti', 'ti.school_id', '=', 'sl.school_id')
                ->where('ti.id', $institutionId)
                ->where('sl.status', 1)
                ->whereNull('sl.deleted_at')
                ->orderBy('sl.id')
                ->get(['sl.id', 'sl.standard_id', 'sl.section_id'])
                ->map(fn ($row) => ['id' => (int) $row->id, 'label' => 'Class '.$row->standard_id.' / Section '.$row->section_id])
                ->all(),
            'SECTION' => DB::table('tagore_academic_sections')
                ->where('institution_id', $institutionId)
                ->where('status', 'active')
                ->orderBy('id')
                ->get(['id', 'name', 'code'])
                ->map(fn ($row) => ['id' => (int) $row->id, 'label' => trim($row->name.' / '.$row->code)])
                ->all(),            'ROOM' => DB::table('tagore_hostel_rooms')
                ->where('institution_id', $institutionId)
                ->where('status', 'active')
                ->orderBy('id')
                ->get(['id', 'hostel_name', 'room_no'])
                ->map(fn ($row) => ['id' => (int) $row->id, 'label' => trim($row->hostel_name.' / '.$row->room_no)])
                ->all(),
            'TRANSPORT' => DB::table('tagore_transport_routes')
                ->where('institution_id', $institutionId)
                ->where('status', 'active')
                ->orderBy('id')
                ->get(['id', 'route_name', 'name'])
                ->map(fn ($row) => ['id' => (int) $row->id, 'label' => (string) ($row->name ?: $row->route_name)])
                ->all(),
            'VEHICLE' => DB::table('tagore_transport_vehicles')
                ->where('institution_id', $institutionId)
                ->where('status', 'active')
                ->orderBy('id')
                ->get(['id', 'registration_no'])
                ->map(fn ($row) => ['id' => (int) $row->id, 'label' => (string) $row->registration_no])
                ->all(),
            default => [],
        };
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