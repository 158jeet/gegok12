<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreKnowledgeAssistantScopeTest extends TestCase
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

    public function test_student_can_search_only_student_articles_in_their_own_institution(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $otherInstitution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
            ->where('school_id', '!=', $institution->school_id)->first();
        if (!$otherInstitution) {
            $this->markTestSkipped('A second active institution is required for the tenant isolation assertion.');
        }

        $student = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6, 'status' => 'active',
            'name' => 'QA Knowledge Student', 'email' => 'knowledge-student-'.bin2hex(random_bytes(4)).'@tagore-demo.local',
        ]);
        $ownDocumentId = DB::table('tagore_ai_knowledge_documents')->insertGetId([
            'institution_id' => $institution->id, 'title' => 'Student attendance guide',
            'category' => 'attendance', 'audience' => 'student',
            'body' => 'Students should check attendance records in the student portal every week.',
            'version' => 1, 'status' => 'published', 'created_by' => $owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherDocumentId = DB::table('tagore_ai_knowledge_documents')->insertGetId([
            'institution_id' => $otherInstitution->id, 'title' => 'Other institution attendance guide',
            'category' => 'attendance', 'audience' => 'student',
            'body' => 'This article belongs to a different institution and must remain private.',
            'version' => 1, 'status' => 'published', 'created_by' => $owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($student)->get(route('tagore.knowledge.index', [
            'institution_id' => $institution->id, 'q' => 'attendance',
        ]))->assertOk()->assertSee('Student attendance guide');

        $this->actingAs($student)->get(route('tagore.knowledge.show', $ownDocumentId))
            ->assertOk()->assertSee('Students should check attendance records');

        $this->actingAs($student)->get(route('tagore.knowledge.show', $otherDocumentId))
            ->assertNotFound();
    }

    public function test_expired_staff_assignment_cannot_open_knowledge_workspace(): void
    {
        $principal = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $principal->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        DB::table('tagore_user_roles')->where('user_id', $principal->id)->where('status', 'active')
            ->update(['end_date' => today()->subDay()->toDateString()]);

        $this->actingAs($principal)->get(route('tagore.knowledge.index', ['institution_id' => $institution->id]))
            ->assertForbidden();
    }
}
