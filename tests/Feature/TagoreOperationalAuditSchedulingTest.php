<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\OperationalAuditService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreOperationalAuditSchedulingTest extends TestCase
{
    public function test_daily_audit_generation_is_idempotent_for_active_role_assignments(): void
    {
        $today = now()->toDateString();

        $this->artisan('tagore:audits:generate', [
            '--date' => $today,
            '--template' => 'PRINCIPAL_DAILY',
        ])->assertExitCode(0);

        $firstCount = DB::table('tagore_operational_audit_instances')
            ->where('template_code', 'PRINCIPAL_DAILY')
            ->where('scheduled_for', $today)
            ->count();

        $this->assertGreaterThan(0, $firstCount);

        $this->artisan('tagore:audits:generate', [
            '--date' => $today,
            '--template' => 'PRINCIPAL_DAILY',
        ])->assertExitCode(0);

        $this->assertSame($firstCount, DB::table('tagore_operational_audit_instances')
            ->where('template_code', 'PRINCIPAL_DAILY')
            ->where('scheduled_for', $today)
            ->count());
        $this->assertSame($firstCount, DB::table('tagore_operational_audit_events')
            ->where('event_type', 'generated')
            ->whereIn('instance_id', DB::table('tagore_operational_audit_instances')
                ->where('template_code', 'PRINCIPAL_DAILY')
                ->where('scheduled_for', $today)
                ->select('id'))
            ->count());
    }

    public function test_overdue_audit_creates_one_alert_and_verified_audit_resolves_it(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('id');
        $principalId = (int) DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.institution_id', $institutionId)
            ->where('ur.status', 'active')
            ->where('r.code', 'PRINCIPAL')
            ->value('ur.user_id');
        $this->assertGreaterThan(0, $principalId);

        $template = DB::table('tagore_operational_audit_templates')
            ->whereNull('institution_id')
            ->where('template_code', 'PRINCIPAL_DAILY')
            ->first();
        $this->assertNotNull($template);

        $scheduledFor = now()->startOfDay();
        $dueAt = $scheduledFor->copy()->setTime(17, 0);
        $instanceId = app(OperationalAuditService::class)->generateInstance(
            (int) $template->id,
            $institutionId,
            $principalId,
            'PRINCIPAL',
            'INSTITUTION',
            $institutionId,
            $scheduledFor,
            $dueAt,
            ['title' => $template->title]
        );

        DB::table('tagore_operational_audit_instances')
            ->where('id', $instanceId)
            ->update(['status' => 'overdue', 'updated_at' => now()]);

        $this->artisan('tagore:audits:escalate')->assertExitCode(0);
        $alertKey = 'AUDIT-OVERDUE-'.$instanceId;
        $this->assertDatabaseHas('tagore_operational_alerts', [
            'alert_key' => $alertKey,
            'institution_id' => $institutionId,
            'severity' => 'high',
            'status' => 'open',
        ]);

        $this->artisan('tagore:audits:escalate')->assertExitCode(0);
        $this->assertSame(1, DB::table('tagore_operational_alerts')->where('alert_key', $alertKey)->count());

        DB::table('tagore_operational_audit_instances')->where('id', $instanceId)->update([
            'status' => 'verified',
            'verification_status' => 'passed',
            'verified_by' => $owner->id,
            'verified_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('tagore:audits:escalate')->assertExitCode(0);
        $this->assertDatabaseHas('tagore_operational_alerts', [
            'alert_key' => $alertKey,
            'status' => 'resolved',
        ]);
        $this->assertDatabaseHas('tagore_operational_alert_events', [
            'event_type' => 'resolved',
            'actor_user_id' => $owner->id,
        ]);
    }
}
