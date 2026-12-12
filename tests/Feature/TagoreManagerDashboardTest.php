<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreManagerDashboardTest extends TestCase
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

    public function test_manager_dashboard_shows_action_items_and_department_health(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('id');
        $departmentId = (int) DB::table('tagore_departments')->where('institution_id', $institutionId)->where('code', 'ACADEMIC')->value('id');

        DB::table('tagore_tasks')->insert([
            'institution_id' => $institutionId,
            'department_id' => $departmentId ?: null,
            'created_by' => $owner->id,
            'assigned_to' => null,
            'title' => 'Command center QA',
            'status' => 'blocked',
            'priority' => 'urgent',
            'progress' => 25,
            'due_at' => now()->subDay(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)
            ->get(route('tagore.dashboard', ['period' => 30]))
            ->assertOk()
            ->assertSee('Command center')
            ->assertSee('Command center QA')
            ->assertSee('Workload')
            ->assertSee('Last 30 days')
            ->assertSee('Created')
            ->assertSee('Completed')
            ->assertSee('Net')
            ->assertSee('Academic');
    }

    public function test_dashboard_renders_real_fee_admission_and_academic_trends_with_role_gating(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $student = User::query()->where('email', 'student@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $student->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();

        DB::table('tagore_payments')->insert([
            'student_id' => $student->id, 'parent_user_id' => null, 'institution_id' => $institution->id,
            'amount' => 1250, 'currency' => 'INR', 'status' => 'success', 'paid_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_admission_leads')->insert([
            'institution_id' => $institution->id, 'lead_no' => 'DASH-'.now()->format('His'),
            'student_name' => 'Dashboard Trend Applicant', 'parent_name' => 'Trend Parent',
            'mobile' => '9000000099', 'status' => 'new', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_results')->insert([
            'student_id' => $student->id, 'institution_id' => $institution->id,
            'academic_year_id' => null, 'exam_name' => 'Dashboard Trend Exam',
            'subject' => 'Mathematics', 'marks' => 82, 'max_marks' => 100,
            'grade' => 'A', 'status' => 'published', 'published_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $academic = DB::table('student_academics')->where('user_id', $student->id)->whereNull('deleted_at')->first();
        $class = DB::table('standards_link')->where('id', $academic->standardLink_id)->firstOrFail();
        $subject = DB::table('subjects')->where('school_id', $student->school_id)
            ->where('academic_year_id', $academic->academic_year_id)->where('standard_id', $class->standard_id)
            ->where('section_id', $class->section_id)->where('status', 1)->whereNull('deleted_at')->first();
        if (!$subject) {
            $subjectId = DB::table('subjects')->insertGetId([
                'school_id' => $student->school_id, 'academic_year_id' => $academic->academic_year_id,
                'standard_id' => $class->standard_id, 'section_id' => $class->section_id,
                'name' => 'Dashboard Mathematics', 'type' => 'core', 'status' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $subject = DB::table('subjects')->where('id', $subjectId)->first();
        }
        $unitId = DB::table('tagore_syllabus_units')->insertGetId([
            'institution_id' => $institution->id, 'school_id' => $student->school_id,
            'academic_year_id' => $academic->academic_year_id, 'standard_link_id' => $class->id,
            'subject_id' => $subject->id, 'unit_code' => 'DASH-U777', 'title' => 'Dashboard unit',
            'sequence_no' => 777, 'planned_sessions' => 4, 'created_by' => $owner->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_syllabus_coverage')->insert([
            'unit_id' => $unitId, 'completed_sessions' => 2, 'status' => 'approved',
            'updated_by' => $owner->id, 'approved_by' => $owner->id,
            'submitted_at' => now(), 'approved_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($owner)->get(route('tagore.dashboard', ['period' => 7]))
            ->assertOk()->assertSee('Fee collection trend')->assertSee('Admissions trend')
            ->assertSee('Academic publication trend')->assertSee('Syllabus coverage')
            ->assertSee('2 of 4 planned sessions completed')->assertSee('Dashboard Mathematics')->assertSee('₹1,250');

        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $teacherRoleId = (int) DB::table('tagore_roles')->where('code', 'TEACHER')->value('id');
        DB::table('tagore_user_roles')->insertOrIgnore([
            'user_id' => $teacher->id, 'role_id' => $teacherRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($teacher)->get(route('tagore.dashboard', ['period' => 7]))
            ->assertOk()->assertDontSee('Fee collection trend')->assertDontSee('Admissions trend')
            ->assertSee('Academic publication trend');
    }

    public function test_manager_can_open_department_performance_profile(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('id');
        $departmentId = (int) DB::table('tagore_departments')->where('institution_id', $institutionId)->where('code', 'ACADEMIC')->value('id');

        $this->actingAs($owner)
            ->get(route('tagore.department.profile', $departmentId))
            ->assertOk()
            ->assertSee('Academic')
            ->assertSee('Employee workload')
            ->assertSee('Pending follow-ups')
            ->assertSee('7-day workload trend');
    }

    public function test_non_manager_cannot_open_department_performance_profile(): void
    {
        $teacher = User::query()->where('usergroup_id', 5)->whereNull('deleted_at')->orderBy('id')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $teacher->school_id)->value('id');
        $departmentId = (int) DB::table('tagore_departments')->where('institution_id', $institutionId)->where('code', 'ACADEMIC')->value('id');

        $this->actingAs($teacher)
            ->get(route('tagore.department.profile', $departmentId))
            ->assertForbidden();
    }


    public function test_manager_can_view_department_analytics_for_multiple_periods(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $departmentId = DB::table('tagore_departments')->where('code', 'ACADEMIC')->value('id');
        $this->assertNotNull($departmentId);

        $this->actingAs($owner)->get(route('tagore.department.profile', ['departmentId' => $departmentId, 'period' => 30]))
            ->assertOk()->assertSee('30-day workload trend')->assertSee('Created in period')->assertSee('Employee performance');

        $this->actingAs($owner)->get(route('tagore.department.profile', ['departmentId' => $departmentId, 'period' => 90]))
            ->assertOk()->assertSee('90-day workload trend');
    }

    public function test_non_manager_cannot_view_department_analytics(): void
    {
        $teacher = User::query()->where('usergroup_id', 5)->whereNull('deleted_at')->firstOrFail();
        $departmentId = DB::table('tagore_departments')->where('code', 'ACADEMIC')->value('id');
        $this->actingAs($teacher)->get(route('tagore.department.profile', ['departmentId' => $departmentId]))->assertForbidden();
    }

    public function test_owner_can_create_department_and_assign_staff(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $teacher = User::query()->where('usergroup_id', 5)->where('school_id', $owner->school_id)->whereNull('deleted_at')->orderBy('id')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')->where('school_id', $owner->school_id)->value('id');
        $code = 'QA' . now()->format('His');

        $this->actingAs($owner)->post(route('tagore.admin.department'), [
            'institution_id' => $institutionId,
            'name' => 'QA Operations',
            'code' => $code,
        ])->assertSessionHas('success', 'Department added.');

        $departmentId = (int) DB::table('tagore_departments')->where('institution_id', $institutionId)->where('code', $code)->value('id');
        $this->assertGreaterThan(0, $departmentId);

        $this->actingAs($owner)->post(route('tagore.admin.department.assign'), [
            'user_id' => $teacher->id,
            'department_id' => $departmentId,
            'designation' => 'QA Coordinator',
            'is_primary' => 1,
        ])->assertSessionHas('success', 'Department assignment saved.');

        $this->assertDatabaseHas('tagore_user_departments', [
            'user_id' => $teacher->id,
            'department_id' => $departmentId,
            'designation' => 'QA Coordinator',
            'is_primary' => 1,
            'status' => 'active',
        ]);
    }

    public function test_manager_can_review_staff_leave_application(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $schoolId = $owner->school_id;
        $academicYearId = (int) DB::table('academic_years')->where('school_id', $schoolId)->orderByDesc('id')->value('id');
        $leaveTypeId = DB::table('leave_types')->where('school_id', $schoolId)->whereNull('deleted_at')->value('id');

        $leaveId = DB::table('teacher_leave_applications')->insertGetId([
            'school_id' => $schoolId,
            'academic_year_id' => $academicYearId,
            'user_id' => $owner->id,
            'from_date' => now()->addDay(),
            'to_date' => now()->addDays(2),
            'leave_type_id' => $leaveTypeId,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)->get(route('tagore.staff.leave'))
            ->assertOk()->assertSee('Staff Leave Management')->assertSee('Pending decisions');

        $this->actingAs($owner)->post(route('tagore.staff.leave.decide', $leaveId), [
            'decision' => 'approved',
            'comments' => 'Approved by management.',
        ])->assertSessionHas('success', 'Leave approved.');

        $this->assertDatabaseHas('teacher_leave_applications', [
            'id' => $leaveId,
            'status' => 'approved',
            'approved_by' => $owner->id,
            'comments' => 'Approved by management.',
        ]);
    }

    public function test_non_manager_cannot_review_staff_leave(): void
    {
        $teacher = User::query()->where('usergroup_id', 5)->whereNull('deleted_at')->orderBy('id')->firstOrFail();

        $this->actingAs($teacher)->get(route('tagore.staff.leave'))->assertForbidden();
        $this->actingAs($teacher)->post(route('tagore.staff.leave.decide', 1), [
            'decision' => 'approved',
            'comments' => 'Non-manager must not decide leave.',
        ])->assertForbidden();
    }

    public function test_staff_can_use_self_service_center_and_submit_leave(): void
    {
        $teacher = User::query()->where('usergroup_id', 5)->whereNull('deleted_at')->orderBy('id')->firstOrFail();
        $schoolId = $teacher->school_id;
        $this->actingAs($teacher)->get(route('tagore.staff.self'))
            ->assertOk()->assertSee('My Staff Center')->assertSee('Apply for leave')->assertSee('My work');

        $academicYearId = (int) DB::table('academic_years')->where('school_id',$schoolId)->orderByDesc('id')->value('id');
        $leaveTypeId = (int) DB::table('leave_types')->where('school_id',$schoolId)->where('status',1)->whereNull('deleted_at')->value('id');
        $this->assertGreaterThan(0,$academicYearId);
        $this->assertGreaterThan(0,$leaveTypeId);

        $from = now()->addDays(5)->toDateString();
        $to = now()->addDays(6)->toDateString();
        $this->actingAs($teacher)->post(route('tagore.staff.self.leave'),[
            'leave_type_id'=>$leaveTypeId,'from_date'=>$from,'to_date'=>$to,'session'=>'day','remarks'=>'Personal work',
        ])->assertSessionHas('success','Leave application submitted for approval.');

        $this->assertDatabaseHas('teacher_leave_applications',[
            'user_id'=>$teacher->id,'school_id'=>$schoolId,'academic_year_id'=>$academicYearId,
            'from_date'=>$from,'to_date'=>$to,'status'=>'pending','remarks'=>'Personal work',
        ]);
    }

    public function test_staff_cannot_submit_overlapping_leave(): void
    {
        $teacher = User::query()->where('usergroup_id',5)->whereNull('deleted_at')->orderBy('id')->firstOrFail();
        $schoolId = $teacher->school_id;
        $academicYearId = (int) DB::table('academic_years')->where('school_id',$schoolId)->orderByDesc('id')->value('id');
        $leaveTypeId = (int) DB::table('leave_types')->where('school_id',$schoolId)->where('status',1)->whereNull('deleted_at')->value('id');
        $from = now()->addDays(10)->toDateString();
        $to = now()->addDays(11)->toDateString();
        $id = DB::table('teacher_leave_applications')->insertGetId([
            'school_id'=>$schoolId,'academic_year_id'=>$academicYearId,'user_id'=>$teacher->id,
            'from_date'=>$from,'to_date'=>$to,'leave_type_id'=>$leaveTypeId,'session'=>'day','status'=>'pending',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->assertGreaterThan(0,$id);

        $this->actingAs($teacher)->post(route('tagore.staff.self.leave'),[
            'leave_type_id'=>$leaveTypeId,'from_date'=>$from,'to_date'=>$to,'session'=>'day',
        ])->assertStatus(422);
        $this->assertSame(1,DB::table('teacher_leave_applications')->where('user_id',$teacher->id)->whereDate('from_date',$from)->count());
    }

    public function test_staff_can_cancel_own_pending_leave(): void
    {
        $teacher = User::query()->where('usergroup_id',5)->whereNull('deleted_at')->orderBy('id')->firstOrFail();
        $schoolId = $teacher->school_id;
        $academicYearId = (int) DB::table('academic_years')->where('school_id',$schoolId)->orderByDesc('id')->value('id');
        $leaveTypeId = (int) DB::table('leave_types')->where('school_id',$schoolId)->where('status',1)->whereNull('deleted_at')->value('id');
        $leaveId = DB::table('teacher_leave_applications')->insertGetId([
            'school_id'=>$schoolId,'academic_year_id'=>$academicYearId,'user_id'=>$teacher->id,
            'from_date'=>now()->addDays(15),'to_date'=>now()->addDays(16),'leave_type_id'=>$leaveTypeId,'session'=>'day',
            'status'=>'pending','created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($teacher)->patch(route('tagore.staff.self.leave.cancel',$leaveId))
            ->assertSessionHas('success','Leave application cancelled.');
        $this->assertDatabaseHas('teacher_leave_applications',['id'=>$leaveId,'user_id'=>$teacher->id,'status'=>'cancelled']);
    }


    public function test_manager_dashboard_exposes_group_erp_snapshot(): void
    {
        $owner = User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $response = $this->actingAs($owner)->get(route('tagore.dashboard'));
        $response->assertOk()->assertSee('Go to work')->assertSee('Fee outstanding')->assertSee('Admissions pipeline');
    }

    public function test_group_control_centre_is_visible_only_to_owner(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();

        $this->actingAs($owner)->get(route('tagore.dashboard'))
            ->assertOk()
            ->assertSee('Group control centre')
            ->assertSee('Institution portfolio')
            ->assertSee('Group fee collections')
            ->assertSee('Platform runtime')
            ->assertSee('Queue driver')
            ->assertSee('Operational assurance')
            ->assertSee('Priority alerts')
            ->assertSee('Recent operational activity');

        $principal = User::query()->where('email', 'principal@tagore-demo.local')->firstOrFail();
        $this->actingAs($principal)->get(route('tagore.dashboard'))
            ->assertOk()
            ->assertDontSee('Group control centre')
            ->assertDontSee('Platform runtime');
    }

    public function test_mobile_dashboard_api_returns_scoped_erp_payload(): void
    {
        $owner = User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $response = $this->actingAs($owner)->get(route('tagore.dashboard.api'));
        $response->assertOk()->assertJsonPath('success', true)->assertJsonStructure([
            'data' => ['user_id','roles','children','institutions','tasks','leave','manager'],
        ]);
    }


}
