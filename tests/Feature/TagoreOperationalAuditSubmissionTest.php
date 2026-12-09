<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\OperationalAuditService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TagoreOperationalAuditSubmissionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        parent::tearDown();
    }

    public function test_assignee_can_submit_all_required_controls_and_attach_private_evidence_for_review(): void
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
            'responses' => [[
                'control_key' => 'attendance',
                'evidence_class' => 'C',
                'value' => 'Register checked',
                'evidence' => UploadedFile::fake()->image('attendance-proof.jpg'),
            ]],
        ])->assertRedirect();

        $this->assertDatabaseHas('tagore_operational_audit_instances', [
            'id' => $instanceId, 'status' => 'submitted', 'verification_status' => 'unverified',
        ]);
        $this->assertDatabaseHas('tagore_operational_audit_responses', [
            'instance_id' => $instanceId, 'control_key' => 'attendance', 'submitted_by' => $teacher->id,
        ]);
        $evidence = DB::table('tagore_operational_audit_evidence')->where('instance_id', $instanceId)->first();
        $this->assertNotNull($evidence);
        $this->assertSame(hash_file('sha256', Storage::disk('local')->path($evidence->path)), $evidence->sha256);

        $this->actingAs($owner)->get(route('tagore.audits.evidence.download', $evidence->id))->assertOk();
        $this->actingAs($teacher)->get(route('tagore.audits.evidence.download', $evidence->id))->assertForbidden();

        try {
            app(OperationalAuditService::class)->verify($instanceId, (int) $owner->id, true, 'Premature verification');
            $this->fail('A passing review must be blocked until attached evidence is independently accepted.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Every attached evidence file', $exception->getMessage());
        }

        $this->actingAs($owner)->patch(route('tagore.audits.evidence.review', $evidence->id), [
            'decision' => 'accepted',
            'review_notes' => 'Original register inspected and fingerprint confirmed.',
        ])->assertRedirect();

        $this->assertDatabaseHas('tagore_operational_audit_evidence', [
            'id' => $evidence->id,
            'review_status' => 'accepted',
            'reviewed_by' => $owner->id,
        ]);

        app(OperationalAuditService::class)->verify($instanceId, (int) $owner->id, true, 'Evidence accepted after inspection.');
        $this->assertDatabaseHas('tagore_operational_audit_instances', [
            'id' => $instanceId,
            'status' => 'verified',
            'verification_status' => 'passed',
        ]);
        $this->assertTrue(app(OperationalAuditService::class)->verifyEventIntegrity($instanceId));
        $this->actingAs($teacher)->get(route('tagore.audits.my'))
            ->assertOk()
            ->assertSee('VERIFIED')
            ->assertSee('read-only after submission');
    }
    public function test_tampered_evidence_is_rejected_and_cannot_support_a_passing_audit(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $teacher = User::query()->where('usergroup_id', 5)->where('school_id', $owner->school_id)->whereNull('deleted_at')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('id');
        $now = now();
        $templateId = (int) DB::table('tagore_operational_audit_templates')->insertGetId([
            'institution_id' => $institutionId,
            'template_code' => 'QA_TAMPER_'.bin2hex(random_bytes(4)),
            'version' => 1, 'title' => 'QA Tamper Review', 'role_code' => 'TEACHER',
            'scope_type' => 'INSTITUTION', 'cadence' => 'daily',
            'controls_json' => json_encode([['key' => 'attendance', 'label' => 'Attendance check', 'evidence_class' => 'C', 'required' => true]]),
            'status' => 'active', 'effective_from' => $now->toDateString(),
            'created_by' => $owner->id, 'created_at' => $now, 'updated_at' => $now,
        ]);

        $instanceId = app(OperationalAuditService::class)->generateInstance(
            $templateId, $institutionId, $teacher->id, 'TEACHER', 'INSTITUTION', $institutionId,
            $now->copy()->startOfDay(), $now->copy()->endOfDay(), ['title' => 'QA Tamper Review']
        );

        $this->actingAs($teacher)->post(route('tagore.audits.submit', $instanceId), [
            'responses' => [[
                'control_key' => 'attendance',
                'evidence_class' => 'C',
                'value' => 'Register checked',
                'evidence' => UploadedFile::fake()->image('attendance-proof.jpg'),
            ]],
        ])->assertRedirect();

        $evidence = DB::table('tagore_operational_audit_evidence')->where('instance_id', $instanceId)->first();
        $this->assertNotNull($evidence);
        Storage::disk('local')->put($evidence->path, 'tampered after upload');

        $this->actingAs($owner)->patch(route('tagore.audits.evidence.review', $evidence->id), [
            'decision' => 'accepted',
            'review_notes' => 'Attempted acceptance after file alteration.',
        ])->assertRedirect()->assertSessionHasErrors('evidence');

        $this->assertDatabaseHas('tagore_operational_audit_evidence', [
            'id' => $evidence->id,
            'review_status' => 'rejected',
            'reviewed_by' => $owner->id,
        ]);

        try {
            app(OperationalAuditService::class)->verify($instanceId, (int) $owner->id, true, 'Tampered evidence');
            $this->fail('Tampered evidence must block a passing audit.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('Every attached evidence file', $exception->getMessage());
        }
    }

}
