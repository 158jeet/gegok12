<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreOperationalAuditManagementTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        parent::tearDown();
    }

    public function test_owner_can_acknowledge_and_reassign_an_alert_with_event_history(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('id');
        $principalId = (int) DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.institution_id', $institutionId)->where('ur.status', 'active')->where('r.code', 'PRINCIPAL')->value('ur.user_id');
        $this->assertGreaterThan(0, $principalId);
        $alertId = (int) DB::table('tagore_operational_alerts')->insertGetId([
            'institution_id' => $institutionId, 'alert_key' => 'QA-ACK-'.bin2hex(random_bytes(5)),
            'severity' => 'high', 'category' => 'operational_audit', 'title' => 'QA audit alert',
            'description' => 'Acceptance fixture', 'status' => 'open', 'assigned_to' => $owner->id,
            'triggered_at' => now(), 'metadata_json' => json_encode(['qa' => true]), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('tagore.audits.alerts.acknowledge', $alertId))->assertRedirect();
        $this->assertDatabaseHas('tagore_operational_alerts', ['id' => $alertId, 'status' => 'acknowledged']);
        $this->assertDatabaseHas('tagore_operational_alert_events', ['alert_id' => $alertId, 'actor_user_id' => $owner->id, 'event_type' => 'acknowledged']);

        $this->actingAs($owner)->patch(route('tagore.audits.alerts.assign', $alertId), ['assignee_user_id' => $principalId])->assertRedirect();
        $this->assertDatabaseHas('tagore_operational_alerts', ['id' => $alertId, 'assigned_to' => $principalId]);
        $this->assertDatabaseHas('tagore_operational_alert_events', ['alert_id' => $alertId, 'actor_user_id' => $owner->id, 'event_type' => 'reassigned']);
    }

    public function test_student_cannot_open_audit_management_or_acknowledge_alerts(): void
    {
        $student = User::query()->where('email', 'student@tagore-demo.local')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $student->school_id)->value('id');
        $alertId = (int) DB::table('tagore_operational_alerts')->insertGetId([
            'institution_id' => $institutionId, 'alert_key' => 'QA-DENY-'.bin2hex(random_bytes(5)),
            'severity' => 'high', 'category' => 'operational_audit', 'title' => 'QA restricted alert',
            'status' => 'open', 'triggered_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($student)->get(route('tagore.audits.index'))->assertForbidden();
        $this->actingAs($student)->post(route('tagore.audits.alerts.acknowledge', $alertId))->assertForbidden();
        $this->assertDatabaseHas('tagore_operational_alerts', ['id' => $alertId, 'status' => 'open']);
    }
}
