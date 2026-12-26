<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreStudent360WorkflowTest extends TestCase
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

    private function fixture(): array
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $student = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6,
            'name' => 'Student 360 QA '.Str::uuid(),
        ]);
        $parent = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 7,
            'name' => 'Student 360 parent '.Str::uuid(),
        ]);
        $parentRoleId = (int) DB::table('tagore_roles')->where('code', 'PARENT')->value('id');
        DB::table('tagore_user_roles')->insert([
            'user_id' => $parent->id, 'role_id' => $parentRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_parent_students')->insert([
            'parent_user_id' => $parent->id, 'student_id' => $student->id, 'relationship' => 'parent',
            'is_primary' => true, 'is_guardian' => true, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$owner, $institution, $student, $parent];
    }

    public function test_parent_can_view_student_360_manage_emergency_contacts_and_download_owned_documents(): void
    {
        [$owner, $institution, $student, $parent] = $this->fixture();

        $this->actingAs($parent)->get(route('tagore.child', $student->id))
            ->assertOk()->assertSee('Homework timeline')->assertSee('Document timeline')->assertSee('Emergency contacts');

        $this->actingAs($parent)->post(route('tagore.students.emergency-contacts.store', $student->id), [
            'contact_name' => 'Primary Guardian', 'relationship' => 'Mother', 'phone' => '+91 98765 43210',
            'alternate_phone' => '+91 91234 56780', 'email' => 'guardian@example.test',
            'priority' => 1, 'can_pickup' => 1, 'notes' => 'Primary emergency contact',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_student_emergency_contacts', [
            'institution_id' => $institution->id, 'student_id' => $student->id,
            'phone' => '+91 98765 43210', 'can_pickup' => 1, 'status' => 'active',
        ]);

        Storage::fake('private');
        $path = 'tagore-documents/'.$institution->id.'/student-360-proof.pdf';
        Storage::disk('private')->put($path, 'private student document');
        $documentId = DB::table('tagore_document_records')->insertGetId([
            'institution_id' => $institution->id, 'owner_type' => 'student', 'owner_id' => $student->id,
            'title' => 'Student identity proof', 'document_type' => 'identity',
            'path' => $path, 'version' => 1, 'access_json' => null, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($parent)->get(route('tagore.students.documents.download', [$student->id, $documentId]))
            ->assertOk()->assertHeader('content-disposition');
    }

    public function test_health_timeline_is_private_readable_by_linked_parent_and_writable_only_by_authorised_staff(): void
    {
        [$owner, $institution, $student, $parent] = $this->fixture();

        $this->actingAs($owner)->post(route('tagore.students.health-records.store', $student->id), [
            'measured_on' => today()->toDateString(),
            'height_cm' => 150,
            'weight_kg' => 45,
            'vision_left' => '6/6',
            'vision_right' => '6/9',
            'dental_status' => 'Routine screening recorded',
            'examiner_name' => 'School Health Officer',
            'notes' => 'Annual school screening.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('tagore_student_health_records', [
            'institution_id' => $institution->id,
            'student_id' => $student->id,
            'height_cm' => 150.00,
            'weight_kg' => 45.00,
            'bmi' => 20.00,
            'recorded_by' => $owner->id,
        ]);

        $this->actingAs($parent)->get(route('tagore.child', $student->id))
            ->assertOk()->assertSee('Health & wellness', false)->assertSee('Annual school screening.')
            ->assertSee('20.00');

        $this->actingAs($parent)->post(route('tagore.students.health-records.store', $student->id), [
            'measured_on' => today()->toDateString(),
            'notes' => 'Parent cannot create a clinical screening entry.',
        ])->assertForbidden();
    }

    public function test_staff_student_directory_is_scoped_and_opens_the_complete_student_profile(): void
    {
        [$owner, $institution, $student, $parent] = $this->fixture();

        $this->actingAs($owner)->get(route('tagore.students.index'))
            ->assertOk()->assertSee('Student directory')->assertSee($student->name)
            ->assertSee($institution->display_name)->assertSee($parent->name);

        $this->actingAs($owner)->get(route('tagore.child', $student->id))
            ->assertOk()->assertSee('Personal details')->assertSee('Academic placement')
            ->assertSee('Parents & guardians', false)->assertSee($parent->name);

        $this->actingAs($parent)->get(route('tagore.students.index'))->assertForbidden();
    }

    public function test_teacher_cannot_open_a_student_outside_an_assigned_class(): void
    {
        [, $institution, $student] = $this->fixture();
        $teacher = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 5,
            'name' => 'Unassigned teacher '.Str::uuid(),
        ]);
        $teacherRoleId = (int) DB::table('tagore_roles')->where('code', 'TEACHER')->value('id');
        DB::table('tagore_user_roles')->insert([
            'user_id' => $teacher->id, 'role_id' => $teacherRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($teacher)->get(route('tagore.child', $student->id))->assertForbidden();
    }

    public function test_parent_cannot_open_or_manage_an_unlinked_students_record(): void
    {
        [, $institution, $student, $parent] = $this->fixture();
        $unlinked = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6, 'name' => 'Unlinked 360 student',
        ]);

        $this->actingAs($parent)->get(route('tagore.child', $unlinked->id))->assertForbidden();
        $this->actingAs($parent)->post(route('tagore.students.emergency-contacts.store', $unlinked->id), [
            'contact_name' => 'Unauthorised', 'relationship' => 'Guardian', 'phone' => '9876543210', 'priority' => 1,
        ])->assertForbidden();
    }
}
