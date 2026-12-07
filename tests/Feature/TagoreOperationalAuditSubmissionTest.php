<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\OperationalAuditService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreOperationalAuditSubmissionTest extends TestCase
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

    public function test_assignee_can_submit_all_required_controls_for_independent_review(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $teacher = User::query()->where('usergroup_id', 5)->where('school_id', $owner->school_id)->whereNull('deleted_at')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('id');
        $now = now();
        $templateId = (int) DB::table('tagore_operational_audit_templates')->insertGetId([
            'institution_id' => $institutionId,
            'template_code' => 'QA_TEACHER_SUBMIT_'.bin2hex(random_bytes(4)),
            'version' => 1, 'title' => 'QA Teacher Submission', 'role_code' => 'TEACHER',
            'scope_type' => 'INSTITUTION', 'cadence' => 'daily',
            'controls_json' => json_encode([['key' => 'attendance', 'label' => 'Attendance check', 'evidence_class' => 'C', 'required' => true]]),
            'status' => 'active', 'effective_from' => $now->toDateString(),
            'created_by' => $owner->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $instanceId = app(OperationalAuditService::class)->generateInstance(
            $templateId, $institutionId, $teacher->id, 'TEACHER', 'INSTITUTION', $institutionId,
            $now->copy()->startOfDay(), $now->copy()->endOfDay(), ['title' => 'QA Teacher Submission']
        );

        $this->actingAs($teacher)->get(route('tagore.audits.my'))->assertOk()->assertSee('QA Teacher Submission');
        $this->actingAs($teacher)->post(route('tagore.audits.submit', $instanceId), [
            'responses' => [['control_key' => 'attendance', 'evidence_class' => 'C', 'value' => 'Register checked']],
        ])->assertRedirect();

        $this->assertDatabaseHas('tagore_operational_audit_instances', [
            'id' => $instanceId, 'status' => 'submitted', 'verification_status' => 'unverified',
        ]);
        $this->assertDatabaseHas('tagore_operational_audit_responses', [
            'instance_id' => $instanceId, 'control_key' => 'attendance', 'submitted_by' => $teacher->id,
        ]);
    }
}
