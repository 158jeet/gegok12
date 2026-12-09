<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreSecurityIncidentTest extends TestCase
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

    private function ownerInstitution(): array
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        return [$owner, $institution];
    }

    public function test_incident_evidence_is_stored_privately_audited_and_downloadable_to_owner(): void
    {
        [$owner, $institution] = $this->ownerInstitution();
        $file = UploadedFile::fake()->image('incident-photo.jpg')->size(300);

        $response = $this->actingAs($owner)->post(route('tagore.security.incidents.store'), [
            'institution_id' => $institution->id,
            'incident_type' => 'injury',
            'severity' => 'high',
            'occurred_at' => now()->subMinutes(10)->toDateTimeString(),
            'location' => 'Science block corridor',
            'description' => 'Synthetic incident report for evidence workflow acceptance.',
            'emergency_contact_name' => 'QA Guardian',
            'emergency_contact_phone' => '+919999999999',
            'evidence' => [$file],
        ])->assertRedirect()->assertSessionHas('success');

        $incident = DB::table('tagore_security_incidents')->where('institution_id', $institution->id)->firstOrFail();
        $evidence = DB::table('tagore_security_incident_evidence')->where('incident_id', $incident->id)->firstOrFail();
        $this->assertSame($owner->id, (int) $incident->reported_by);
        $this->assertSame('high', $incident->severity);
        $this->assertSame(64, strlen($evidence->sha256));
        $this->assertStringStartsWith('security-incidents/'.$institution->id.'/'.$incident->id.'/', $evidence->storage_path);
        Storage::disk('local')->assertExists($evidence->storage_path);

        $this->assertDatabaseHas('tagore_security_events', [
            'institution_id' => $institution->id,
            'actor_user_id' => $owner->id,
            'event_type' => 'SECURITY_INCIDENT_REPORTED',
            'subject_id' => $incident->id,
        ]);

        $this->actingAs($owner)->get(route('tagore.security.incidents.evidence', [$incident->id, $evidence->id]))
            ->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_incident_status_changes_are_audited_and_non_security_roles_cannot_download_evidence(): void
    {
        [$owner, $institution] = $this->ownerInstitution();
        $incidentId = DB::table('tagore_security_incidents')->insertGetId([
            'institution_id' => $institution->id, 'reported_by' => $owner->id,
            'incident_type' => 'security', 'severity' => 'medium',
            'occurred_at' => now()->subHour(), 'location' => 'Main gate',
            'description' => 'Synthetic incident for status review.',
            'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $path = 'security-incidents/'.$institution->id.'/'.$incidentId.'/evidence.pdf';
        Storage::disk('local')->put($path, 'synthetic evidence');
        $evidenceId = DB::table('tagore_security_incident_evidence')->insertGetId([
            'incident_id' => $incidentId, 'storage_path' => $path, 'original_name' => 'evidence.pdf',
            'mime_type' => 'application/pdf', 'size_bytes' => 17, 'sha256' => hash('sha256', 'synthetic evidence'),
            'duplicate_of_evidence_id' => null, 'uploaded_by' => $owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($owner)->patch(route('tagore.security.incidents.status', $incidentId), [
            'status' => 'investigating',
        ])->assertRedirect();

        Storage::disk('local')->put($path, 'tampered evidence');
        $this->actingAs($owner)->get(route('tagore.security.incidents.evidence', [$incidentId, $evidenceId]))
            ->assertStatus(409);
        $this->assertDatabaseHas('tagore_security_events', [
            'institution_id' => $institution->id,
            'event_type' => 'SECURITY_INCIDENT_EVIDENCE_INTEGRITY_FAILURE',
            'subject_id' => $evidenceId,
        ]);

        $this->assertDatabaseHas('tagore_security_incidents', ['id' => $incidentId, 'status' => 'investigating', 'reviewed_by' => $owner->id]);
        $this->assertDatabaseHas('tagore_security_events', [
            'institution_id' => $institution->id,
            'event_type' => 'SECURITY_INCIDENT_STATUS_INVESTIGATING',
            'subject_id' => $incidentId,
        ]);

        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $this->actingAs($teacher)->get(route('tagore.security.incidents.evidence', [$incidentId, $evidenceId]))
            ->assertForbidden();
    }

    public function test_incident_upload_rejects_an_institution_outside_the_owner_scope(): void
    {
        [$owner, $institution] = $this->ownerInstitution();
        $principal = User::factory()->create([
            'school_id' => $owner->school_id, 'usergroup_id' => 5,
            'name' => 'Security Incident QA Principal '.Str::uuid(),
        ]);
        $principalRoleId = (int) DB::table('tagore_roles')->where('code', 'PRINCIPAL')->value('id');
        DB::table('tagore_user_roles')->insert([
            'user_id' => $principal->id, 'role_id' => $principalRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $foreignSchoolId = DB::table('schools')->insertGetId([
            'name' => 'Security Incident QA '.Str::uuid(),
            'email' => 'security-incident-'.Str::uuid().'@tagore-demo.local',
            'status' => 1, 'slug' => 'security-incident-'.Str::uuid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $foreignInstitutionId = DB::table('tagore_institutions')->insertGetId([
            'tagore_group_id' => DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('tagore_group_id'),
            'school_id' => $foreignSchoolId, 'code' => 'SEC-'.strtoupper(Str::random(8)),
            'display_name' => 'Foreign Security Institution', 'type' => 'school', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($principal)->post(route('tagore.security.incidents.store'), [
            'institution_id' => $foreignInstitutionId,
            'incident_type' => 'security', 'severity' => 'low',
            'occurred_at' => now()->subMinute()->toDateTimeString(),
            'location' => 'Foreign campus', 'description' => 'Must not be accepted.',
        ])->assertForbidden();

        $this->assertDatabaseMissing('tagore_security_incidents', ['institution_id' => $foreignInstitutionId]);
    }
}
