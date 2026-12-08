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
        $this->assertTrue(app(OperationalAuditService::class)->verifyEventIntegrity($instanceId));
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

    public function test_daily_generator_creates_idempotent_department_hostel_room_transport_and_vehicle_scoped_audits(): void
    {
        $this->assertDatabaseHas('tagore_operational_audit_templates', ['template_code' => 'HOSTEL_SUPERINTENDENT_DAILY', 'scope_type' => 'HOSTEL']);
        $this->assertDatabaseHas('tagore_operational_audit_templates', ['template_code' => 'WARDEN_DAILY', 'scope_type' => 'ROOM']);
        $this->assertDatabaseHas('tagore_operational_audit_templates', ['template_code' => 'MESS_INCHARGE_DAILY', 'scope_type' => 'HOSTEL']);
        $this->assertDatabaseHas('tagore_operational_audit_templates', ['template_code' => 'TRANSPORT_INCHARGE_DAILY', 'scope_type' => 'TRANSPORT']);
        $this->assertDatabaseHas('tagore_operational_audit_templates', ['template_code' => 'TRANSPORT_VEHICLE_DAILY', 'scope_type' => 'VEHICLE']);
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('id');
        $suffix = bin2hex(random_bytes(4));
        $now = now();

        $roomId = (int) DB::table('tagore_hostel_rooms')->insertGetId([
            'institution_id' => $institutionId, 'hostel_name' => 'QA Hostel '.$suffix, 'room_no' => 'QA-'.$suffix,
            'beds' => 2, 'fee' => 0, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $departmentId = (int) DB::table('tagore_departments')->insertGetId([
            'institution_id' => $institutionId, 'name' => 'QA Department '.$suffix, 'code' => 'QA-'.$suffix,
            'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);
        $routeId = (int) DB::table('tagore_transport_routes')->insertGetId([
            'institution_id' => $institutionId, 'academic_year_id' => null, 'route_code' => 'QA-'.$suffix,
            'route_name' => 'QA Route '.$suffix, 'annual_amount' => 0, 'status' => 'active',
            'created_at' => $now, 'updated_at' => $now,
        ]);
        $vehicleId = (int) DB::table('tagore_transport_vehicles')->insertGetId([
            'institution_id' => $institutionId, 'registration_no' => 'QA-'.$suffix, 'vehicle_type' => 'bus',
            'capacity' => 40, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $scopes = [
            ['DEPARTMENT', $departmentId],
            ['HOSTEL', $institutionId],
            ['ROOM', $roomId],
            ['TRANSPORT', $routeId],
            ['VEHICLE', $vehicleId],
        ];

        foreach ($scopes as [$scopeType, $scopeId]) {
            $templateCode = 'QA_SCOPE_'.$scopeType.'_'.$suffix;
            DB::table('tagore_operational_audit_templates')->insert([
                'institution_id' => $institutionId,
                'template_code' => $templateCode,
                'version' => 1,
                'title' => 'QA '.$scopeType.' scope audit',
                'role_code' => 'OWNER',
                'scope_type' => $scopeType,
                'cadence' => 'daily',
                'schedule_json' => json_encode(['due_time' => '17:00'], JSON_THROW_ON_ERROR),
                'controls_json' => json_encode([['key' => 'scope_check', 'label' => 'Confirm scope controls', 'evidence_class' => 'C', 'required' => true]], JSON_THROW_ON_ERROR),
                'status' => 'active',
                'effective_from' => $now->toDateString(),
                'created_by' => $owner->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $this->artisan('tagore:audits:generate', ['--date' => $now->toDateString(), '--template' => $templateCode])->assertExitCode(0);
            $this->assertDatabaseHas('tagore_operational_audit_instances', [
                'template_code' => $templateCode,
                'institution_id' => $institutionId,
                'scope_type' => $scopeType,
                'scope_id' => $scopeId,
                'assignee_user_id' => $owner->id,
            ]);

            $this->artisan('tagore:audits:generate', ['--date' => $now->toDateString(), '--template' => $templateCode])->assertExitCode(0);
            $this->assertSame(1, DB::table('tagore_operational_audit_instances')
                ->where('template_code', $templateCode)
                ->where('scope_type', $scopeType)
                ->where('scope_id', $scopeId)
                ->count());
        }
    }

    public function test_deployment_verifier_fails_closed_when_daily_audit_instances_are_missing(): void
    {
        DB::table('tagore_operational_audit_instances')->delete();

        $this->artisan('tagore:audits:verify-deployment', [
            '--date' => now()->toDateString(),
        ])->assertExitCode(1);
    }

}
