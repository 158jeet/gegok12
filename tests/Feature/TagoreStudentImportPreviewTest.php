<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\StandardLink;
use App\Models\Standard;
use App\Models\Section;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreStudentImportPreviewTest extends TestCase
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

    public function test_student_workbook_is_staged_and_validated_without_creating_accounts(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $academicYear = DB::table('academic_years')->where('school_id', $institution->school_id)
            ->where('status', 1)->whereNull('deleted_at')->orderByDesc('id')->firstOrFail();
        $standardLink = StandardLink::where('school_id', $institution->school_id)
            ->where('academic_year_id', $academicYear->id)->firstOrFail();
        $standard = Standard::findOrFail($standardLink->standard_id);
        $section = Section::findOrFail($standardLink->section_id);

        $admission = 'IMP'.strtoupper(Str::random(9));
        $studentMobile = '9'.random_int(100000000, 999999999);
        $parentMobile = '8'.random_int(100000000, 999999999);
        $csv = implode(',', [
            'firstname','lastname','mobile_no','gender','date_of_birth','joining_date',
            'class','section','admission_number','parent_firstname','parent_mobile_no',
        ])."\n".implode(',', [
            'Preview','Student',$studentMobile,'male','2012-01-15','2026-04-01',
            '"'.$standard->name.'"','"'.$section->name.'"',$admission,'QAParent',$parentMobile,
        ])."\n";
        $file = UploadedFile::fake()->createWithContent('students.csv', $csv)->mimeType('text/csv');
        $userCountBefore = User::query()->count();

        $this->actingAs($owner)->post(route('tagore.student-import.preview'), [
            'institution_id' => $institution->id,
            'workbook' => $file,
        ])->assertRedirect();

        $batch = DB::table('tagore_student_import_batches')->where('uploaded_by', $owner->id)
            ->orderByDesc('id')->firstOrFail();
        $this->assertSame('previewed', $batch->status);
        $this->assertSame(1, (int) $batch->row_count);
        $this->assertSame(1, (int) $batch->valid_rows);
        $this->assertSame(0, (int) $batch->invalid_rows);
        $this->assertSame((int) $academicYear->id, (int) $batch->academic_year_id);
        $this->assertSame($userCountBefore, User::query()->count());
        $this->assertDatabaseMissing('users', ['registration_number' => $admission]);
        Storage::disk('local')->assertExists($batch->storage_path);
        $preview = json_decode($batch->preview_json, true);
        $this->assertSame($admission, $preview['rows'][0]['admission_number']);
        $this->assertDatabaseHas('tagore_student_import_batch_events', [
            'batch_id' => $batch->id,
            'institution_id' => $institution->id,
            'actor_id' => $owner->id,
            'event_type' => 'PREVIEW_CREATED',
        ]);
    }

    public function test_student_import_preview_reports_missing_required_fields_without_partial_writes(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $csv = "firstname,lastname,mobile_no,gender,date_of_birth,joining_date,class,section,admission_number,parent_firstname,parent_mobile_no\n"
            ."Preview,,9999990001,male,2012-01-15,2026-04-01,10,A,IMPINVALID,QAParent,9999990002\n";
        $file = UploadedFile::fake()->createWithContent('invalid-students.csv', $csv)->mimeType('text/csv');
        $userCountBefore = User::query()->count();

        $this->actingAs($owner)->post(route('tagore.student-import.preview'), [
            'institution_id' => $institution->id,
            'workbook' => $file,
        ])->assertRedirect();

        $batch = DB::table('tagore_student_import_batches')->where('uploaded_by', $owner->id)
            ->orderByDesc('id')->firstOrFail();
        $this->assertSame(0, (int) $batch->valid_rows);
        $this->assertSame(1, (int) $batch->invalid_rows);
        $this->assertSame($userCountBefore, User::query()->count());
        $preview = json_decode($batch->preview_json, true);
        $this->assertStringContainsString('lastname', $preview['errors'][0]['message']);
    }

    public function test_approved_student_import_creates_student_and_parent_accounts_atomically(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $academicYear = DB::table('academic_years')->where('school_id', $institution->school_id)
            ->where('status', 1)->whereNull('deleted_at')->orderByDesc('id')->firstOrFail();
        $standardLink = StandardLink::where('school_id', $institution->school_id)
            ->where('academic_year_id', $academicYear->id)->firstOrFail();
        $standard = Standard::findOrFail($standardLink->standard_id);
        $section = Section::findOrFail($standardLink->section_id);

        $planId = DB::table('plans')->insertGetId([
            'cycle' => 1, 'name' => 'qa-student-import-success-'.Str::random(8),
            'display_name' => 'QA Student Import Success', 'order' => 1, 'is_active' => 1,
            'amount' => 0, 'no_of_members' => 10000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('subscriptions')->where('school_id', $institution->school_id)->delete();
        DB::table('subscriptions')->insert([
            'school_id' => $institution->school_id, 'user_id' => $owner->id, 'plan_id' => $planId,
            'status' => 'approve', 'end_date' => now()->addYear()->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $admission = 'IMP'.strtoupper(Str::random(9));
        $studentEmail = strtolower('student-success-'.Str::random(8).'@tagore-demo.local');
        $parentEmail = strtolower('parent-success-'.Str::random(8).'@tagore-demo.local');
        $studentMobile = '9'.random_int(100000000, 999999999);
        $parentMobile = '8'.random_int(100000000, 999999999);
        $csv = 'firstname,lastname,mobile_no,email,gender,date_of_birth,joining_date,class,section,admission_number,parent_firstname,parent_lastname,parent_mobile_no,parent_email'
            ."\n".implode(',', [
                'Successful','Import',$studentMobile,$studentEmail,'male','2012-01-15','2026-04-01',
                '"'.$standard->name.'"','"'.$section->name.'"',$admission,'QAParent','Success',$parentMobile,$parentEmail,
            ])."\n";
        $file = UploadedFile::fake()->createWithContent('students-success.csv', $csv)->mimeType('text/csv');

        $this->actingAs($owner)->post(route('tagore.student-import.preview'), [
            'institution_id' => $institution->id, 'workbook' => $file,
        ])->assertRedirect();
        $batch = DB::table('tagore_student_import_batches')->where('uploaded_by', $owner->id)
            ->orderByDesc('id')->firstOrFail();
        $this->assertSame('previewed', $batch->status);
        $this->assertSame(1, (int) $batch->valid_rows);
        $this->assertSame(0, (int) $batch->invalid_rows);

        $this->actingAs($owner)->post(route('tagore.student-import.apply', $batch->id))
            ->assertRedirect(route('tagore.student-import.show', $batch->id))
            ->assertSessionHas('success');

        $batch = DB::table('tagore_student_import_batches')->where('id', $batch->id)->firstOrFail();
        $this->assertSame('applied', $batch->status);
        $this->assertNotNull($batch->applied_at);
        $this->assertDatabaseHas('users', [
            'school_id' => $institution->school_id, 'usergroup_id' => 6,
            'registration_number' => $admission, 'email' => $studentEmail,
        ]);
        $this->assertDatabaseHas('users', [
            'school_id' => $institution->school_id, 'usergroup_id' => 7, 'email' => $parentEmail,
        ]);
        $this->assertDatabaseHas('tagore_student_import_batch_events', [
            'batch_id' => $batch->id, 'event_type' => 'BATCH_APPLIED', 'actor_id' => $owner->id,
        ]);
    }

    public function test_approved_student_import_rolls_back_every_prior_row_if_a_later_row_becomes_invalid(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $academicYear = DB::table('academic_years')->where('school_id', $institution->school_id)
            ->where('status', 1)->whereNull('deleted_at')->orderByDesc('id')->firstOrFail();
        $standardLink = StandardLink::where('school_id', $institution->school_id)
            ->where('academic_year_id', $academicYear->id)->firstOrFail();
        $standard = Standard::findOrFail($standardLink->standard_id);
        $section = Section::findOrFail($standardLink->section_id);

        $planId = DB::table('plans')->insertGetId([
            'cycle' => 1, 'name' => 'qa-student-import-'.Str::random(8),
            'display_name' => 'QA Student Import', 'order' => 1, 'is_active' => 1,
            'amount' => 0, 'no_of_members' => 10000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('subscriptions')->where('school_id', $institution->school_id)->delete();
        DB::table('subscriptions')->insert([
            'school_id' => $institution->school_id, 'user_id' => $owner->id, 'plan_id' => $planId,
            'status' => 'approve', 'end_date' => now()->addYear()->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $admissionOne = 'IMP'.strtoupper(Str::random(9));
        $admissionTwo = 'IMP'.strtoupper(Str::random(9));
        $emailOne = strtolower('student-one-'.Str::random(8).'@tagore-demo.local');
        $emailTwo = strtolower('student-two-'.Str::random(8).'@tagore-demo.local');
        $mobileOne = '9'.random_int(100000000, 999999999);
        $mobileTwo = '9'.random_int(100000000, 999999999);
        $parentMobileOne = '8'.random_int(100000000, 999999999);
        $parentMobileTwo = '8'.random_int(100000000, 999999999);
        $headers = 'firstname,lastname,mobile_no,email,gender,date_of_birth,joining_date,class,section,admission_number,parent_firstname,parent_lastname,parent_mobile_no,parent_email';
        $rowOne = implode(',', ['First','Batch',$mobileOne,$emailOne,'male','2012-01-15','2026-04-01','"'.$standard->name.'"','"'.$section->name.'"',$admissionOne,'Parent','One',$parentMobileOne,'parent-one-'.Str::random(8).'@tagore-demo.local']);
        $rowTwo = implode(',', ['Second','Batch',$mobileTwo,$emailTwo,'male','2012-02-15','2026-04-01','"'.$standard->name.'"','"'.$section->name.'"',$admissionTwo,'Parent','Two',$parentMobileTwo,'parent-two-'.Str::random(8).'@tagore-demo.local']);
        $file = UploadedFile::fake()->createWithContent('students-atomic.csv', $headers."\n".$rowOne."\n".$rowTwo."\n")->mimeType('text/csv');

        $this->actingAs($owner)->post(route('tagore.student-import.preview'), [
            'institution_id' => $institution->id, 'workbook' => $file,
        ])->assertRedirect();
        $batch = DB::table('tagore_student_import_batches')->where('uploaded_by', $owner->id)
            ->orderByDesc('id')->firstOrFail();
        $this->assertSame(2, (int) $batch->valid_rows);
        $this->assertSame(0, (int) $batch->invalid_rows);
        $preview = json_decode($batch->preview_json, true);
        $this->assertSame($emailTwo, $preview['rows'][1]['student_email']);

        $duplicateHolder = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 7,
            'name' => 'QA duplicate email holder', 'email' => $emailTwo,
            'mobile_no' => '7'.random_int(100000000, 999999999),
        ]);
        DB::table('users')->where('id', $duplicateHolder->id)->update([
            'school_id' => $institution->school_id, 'usergroup_id' => 7, 'email' => $emailTwo,
        ]);
        $this->assertDatabaseHas('users', ['school_id' => $institution->school_id, 'email' => $emailTwo]);
        $this->assertTrue(User::withoutGlobalScopes()->where('school_id', $institution->school_id)->where('email', $emailTwo)->exists());
        $userCountBeforeApply = User::query()->count();

        $this->actingAs($owner)->post(route('tagore.student-import.apply', $batch->id))
            ->assertRedirect()->assertSessionHasErrors('batch');

        $batch = DB::table('tagore_student_import_batches')->where('id', $batch->id)->firstOrFail();
        $this->assertSame('failed', $batch->status);
        $this->assertStringContainsString('Student email already exists', $batch->error_message);
        $this->assertSame($userCountBeforeApply, User::query()->count());
        $this->assertDatabaseMissing('users', ['registration_number' => $admissionOne]);
        $this->assertDatabaseHas('tagore_student_import_batch_events', [
            'batch_id' => $batch->id, 'event_type' => 'BATCH_APPLY_FAILED', 'actor_id' => $owner->id,
        ]);
    }
}
