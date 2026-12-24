<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreParentDocumentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_parent_sees_and_downloads_only_shared_documents_for_linked_children(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $studentId = (int) DB::table('tagore_parent_students')->where('parent_user_id', $parent->id)
            ->where('status', 'active')->value('student_id');
        $student = User::query()->whereKey($studentId)->where('usergroup_id', 6)->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $student->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->value('id');
        $this->assertGreaterThan(0, $institutionId);

        Storage::fake('private');
        $path = 'tagore-documents/'.$institutionId.'/parent-shared-record.pdf';
        Storage::disk('private')->put($path, 'parent-accessible document');
        $documentId = DB::table('tagore_document_records')->insertGetId([
            'institution_id' => $institutionId, 'owner_type' => 'student', 'owner_id' => $studentId,
            'title' => 'Parent QA Shared Certificate', 'document_type' => 'certificate',
            'path' => $path, 'version' => 1, 'access_json' => null, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_document_records')->insert([
            'institution_id' => $institutionId, 'owner_type' => 'student', 'owner_id' => $studentId,
            'title' => 'Parent QA Staff Only Record', 'document_type' => 'internal',
            'path' => $path, 'version' => 1, 'access_json' => json_encode(['roles' => ['TEACHER']]),
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $unlinked = User::factory()->create([
            'name' => 'Unlinked Document Student '.Str::upper(Str::random(5)),
            'school_id' => $student->school_id, 'usergroup_id' => 6,
        ]);
        DB::table('tagore_document_records')->insert([
            'institution_id' => $institutionId, 'owner_type' => 'student', 'owner_id' => $unlinked->id,
            'title' => 'Parent QA Unlinked Record', 'document_type' => 'certificate',
            'path' => $path, 'version' => 1, 'access_json' => null, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($parent)->get(route('tagore.parent.documents'))
            ->assertOk()->assertSee('Parent QA Shared Certificate')
            ->assertDontSee('Parent QA Staff Only Record')
            ->assertDontSee('Parent QA Unlinked Record')
            ->assertSee(route('tagore.students.documents.download', [$studentId, $documentId]));

        $this->actingAs($parent)->get(route('tagore.students.documents.download', [$studentId, $documentId]))
            ->assertOk()->assertHeader('content-disposition');
    }

    public function test_non_parent_cannot_open_parent_document_center(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->get(route('tagore.parent.documents'))->assertForbidden();
    }
}
