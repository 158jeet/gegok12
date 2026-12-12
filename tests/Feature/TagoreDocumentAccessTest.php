<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class TagoreDocumentAccessTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    private function createSecondInstitution(object $firstInstitution): object
    {
        $now = now();
        $schoolId = DB::table('schools')->insertGetId([
            'name' => 'Document Scope Test School',
            'email' => 'document-scope-'.uniqid().'@tagore-demo.local',
            'phone' => sprintf('9%09d', random_int(1, 999999999)),
            'status' => 1,
            'slug' => 'document-scope-'.uniqid(),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $groupId = (int) DB::table('tagore_groups')->where('code', 'TAGORE')->value('id');
        $institutionId = DB::table('tagore_institutions')->insertGetId([
            'tagore_group_id' => $groupId,
            'school_id' => $schoolId,
            'code' => 'DOC-SCOPE-'.$schoolId,
            'display_name' => 'Document Scope Test School',
            'type' => 'school',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return DB::table('tagore_institutions')->where('id', $institutionId)->first();
    }

    private function createDocument(int $institutionId, ?string $accessRoles = null): int
    {
        $documentId = DB::table('tagore_document_records')->insertGetId([
            'institution_id' => $institutionId,
            'owner_type' => null,
            'owner_id' => null,
            'title' => 'Policy document',
            'document_type' => 'policy',
            'path' => 'tagore-documents/'.$institutionId.'/policy.pdf',
            'version' => 1,
            'access_json' => $accessRoles,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tagore_document_versions')->insert([
            'document_id' => $documentId,
            'version' => 1,
            'path' => 'tagore-documents/'.$institutionId.'/policy.pdf',
            'original_name' => 'policy.pdf',
            'mime_type' => 'application/pdf',
            'size_bytes' => 128,
            'uploaded_by' => null,
            'sha256' => hash('sha256', 'policy'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $documentId;
    }

    public function test_document_versions_obey_the_document_role_allowlist(): void
    {
        $principal = User::query()->where('email', 'principal@tagore-demo.local')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $principal->school_id)->value('id');
        $documentId = $this->createDocument($institutionId, json_encode(['roles' => ['HR']]));

        $this->actingAs($principal)
            ->getJson(route('tagore.documents.versions', $documentId))
            ->assertForbidden();
    }

    public function test_document_version_api_does_not_expose_private_storage_paths_or_hashes(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('id');
        $documentId = $this->createDocument($institutionId);

        $this->actingAs($owner)
            ->getJson(route('tagore.documents.versions', $documentId))
            ->assertOk()
            ->assertJsonPath('document_id', $documentId)
            ->assertJsonPath('versions.0.original_name', 'policy.pdf')
            ->assertJsonMissingPath('versions.0.path')
            ->assertJsonMissingPath('versions.0.sha256');
    }

    public function test_document_upload_rejects_a_student_owned_by_another_institution(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $firstInstitution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->orderBy('id')->firstOrFail();
        $otherInstitution = $this->createSecondInstitution($firstInstitution);
        $foreignStudent = User::factory()->create([
            'school_id' => $otherInstitution->school_id,
            'usergroup_id' => 6,
            'name' => 'Foreign document student',
        ]);
        Storage::fake('private');

        $this->actingAs($owner)->post(route('tagore.documents.upload'), [
            'institution_id' => $firstInstitution->id,
            'title' => 'Foreign student record',
            'document_type' => 'identity',
            'owner_type' => 'student',
            'owner_id' => $foreignStudent->id,
            'file' => UploadedFile::fake()->create('identity.pdf', 100, 'application/pdf'),
        ])->assertStatus(422);

        $this->assertDatabaseMissing('tagore_document_records', ['title' => 'Foreign student record']);
    }

    public function test_document_paths_cannot_be_written_through_generic_operations_crud(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();

        $this->actingAs($owner)
            ->post(route('tagore.operations.store', ['module' => 'document']), [
                'institution_id' => DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('id'),
                'title' => 'Forged document path',
                'document_type' => 'policy',
                'path' => '../../.env',
                'version' => 1,
                'status' => 'active',
            ])
            ->assertNotFound();

        $this->assertDatabaseMissing('tagore_document_records', ['title' => 'Forged document path']);
    }

    public function test_institution_scoped_owner_cannot_read_another_institutions_document_history(): void
    {
        $firstInstitution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->orderBy('id')->firstOrFail();
        $otherInstitution = $this->createSecondInstitution($firstInstitution);

        $scopedOwner = User::factory()->create([
            'school_id' => $firstInstitution->school_id,
            'usergroup_id' => 3,
            'name' => 'Scoped Tagore Owner',
        ]);
        $ownerRoleId = (int) DB::table('tagore_roles')->where('code', 'OWNER')->value('id');
        DB::table('tagore_user_roles')->insert([
            'user_id' => $scopedOwner->id,
            'role_id' => $ownerRoleId,
            'institution_id' => $firstInstitution->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $documentId = $this->createDocument((int) $otherInstitution->id);

        $this->actingAs($scopedOwner)
            ->getJson(route('tagore.documents.versions', $documentId))
            ->assertNotFound();
    }
}
