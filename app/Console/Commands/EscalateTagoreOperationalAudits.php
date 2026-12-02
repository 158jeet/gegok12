<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class EscalateTagoreOperationalAudits extends Command
{
    protected $signature = 'tagore:audits:escalate';

    protected $description = 'Mark overdue operational audits and create or resolve Owner-visible alerts.';

    public function handle(): int
    {
        $now = now();
        $pending = DB::table('tagore_operational_audit_instances')
            ->where('status', 'pending')
            ->where('due_at', '<', $now)
            ->orderBy('id')
            ->get();

        $markedOverdue = 0;
        foreach ($pending as $instance) {
            DB::transaction(function () use ($instance, $now, &$markedOverdue): void {
                $updated = DB::table('tagore_operational_audit_instances')
                    ->where('id', $instance->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'overdue', 'updated_at' => $now]);

                if ($updated === 1) {
                    $markedOverdue++;
                    DB::table('tagore_operational_audit_events')->insert([
                        'instance_id' => $instance->id,
                        'actor_user_id' => null,
                        'event_type' => 'overdue',
                        'payload_json' => json_encode(['due_at' => $instance->due_at], JSON_THROW_ON_ERROR),
                        'occurred_at' => $now,
                    ]);
                }
            });
        }

        $actionable = DB::table('tagore_operational_audit_instances')
            ->whereIn('status', ['overdue', 'failed'])
            ->orderBy('id')
            ->get();

        $createdAlerts = 0;
        foreach ($actionable as $instance) {
            $failed = $instance->status === 'failed';
            $kind = $failed ? 'FAILED' : 'OVERDUE';
            $alertKey = 'AUDIT-'.$kind.'-'.$instance->id;
            $inserted = DB::table('tagore_operational_alerts')->insertOrIgnore([
                'institution_id' => $instance->institution_id,
                'alert_key' => $alertKey,
                'severity' => $failed ? 'critical' : 'high',
                'category' => 'operational_audit',
                'title' => ($failed ? 'Audit failed: ' : 'Audit overdue: ').$instance->template_code,
                'description' => 'Assigned role '.$instance->assigned_role_code.' has an audit requiring Owner or Principal attention.',
                'status' => 'open',
                'assigned_to' => $instance->assignee_user_id,
                'triggered_at' => $now,
                'due_at' => $instance->due_at,
                'metadata_json' => json_encode([
                    'audit_instance_id' => (int) $instance->id,
                    'template_code' => $instance->template_code,
                    'assigned_role_code' => $instance->assigned_role_code,
                    'assignee_user_id' => (int) $instance->assignee_user_id,
                ], JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($inserted === 1) {
                $createdAlerts++;
                $alertId = (int) DB::table('tagore_operational_alerts')->where('alert_key', $alertKey)->value('id');
                DB::table('tagore_operational_alert_events')->insert([
                    'alert_id' => $alertId,
                    'actor_user_id' => null,
                    'event_type' => 'triggered',
                    'payload_json' => json_encode(['audit_instance_id' => (int) $instance->id, 'reason' => strtolower($kind)], JSON_THROW_ON_ERROR),
                    'occurred_at' => $now,
                ]);
            }
        }

        $openAlerts = DB::table('tagore_operational_alerts')
            ->where('category', 'operational_audit')
            ->whereIn('status', ['open', 'acknowledged'])
            ->orderBy('id')
            ->get();

        $resolvedAlerts = 0;
        foreach ($openAlerts as $alert) {
            $metadata = json_decode((string) $alert->metadata_json, true);
            $instanceId = (int) ($metadata['audit_instance_id'] ?? 0);
            if ($instanceId <= 0) {
                continue;
            }
            $instance = DB::table('tagore_operational_audit_instances')->where('id', $instanceId)->first();
            if (!$instance || $instance->status !== 'verified') {
                continue;
            }

            DB::transaction(function () use ($alert, $instance, $now, &$resolvedAlerts): void {
                $updated = DB::table('tagore_operational_alerts')
                    ->where('id', $alert->id)
                    ->whereIn('status', ['open', 'acknowledged'])
                    ->update(['status' => 'resolved', 'resolved_at' => $now, 'updated_at' => $now]);

                if ($updated === 1) {
                    $resolvedAlerts++;
                    DB::table('tagore_operational_alert_events')->insert([
                        'alert_id' => $alert->id,
                        'actor_user_id' => $instance->verified_by,
                        'event_type' => 'resolved',
                        'payload_json' => json_encode(['audit_instance_id' => (int) $instance->id], JSON_THROW_ON_ERROR),
                        'occurred_at' => $now,
                    ]);
                }
            });
        }

        $this->info("Operational audit escalation: {$markedOverdue} marked overdue, {$createdAlerts} alerts created, {$resolvedAlerts} alerts resolved.");
        return self::SUCCESS;
    }
}
