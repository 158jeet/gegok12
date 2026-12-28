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

    public function test_school_dashboard_surfaces_scoped_attendance_dues_timetable_and_upcoming_events(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $academic = DB::table('student_academics as sa')->join('users as u', 'u.id', '=', 'sa.user_id')
            ->where('u.school_id', $owner->school_id)->where('u.usergroup_id', 6)
            ->whereNull('u.deleted_at')->whereNull('sa.deleted_at')->orderByDesc('sa.id')
            ->first(['sa.*', 'u.id as student_id', 'u.name as student_name']);
        $this->assertNotNull($academic);
        $class = DB::table('standards_link')->where('id', $academic->standardLink_id)->firstOrFail();
        $className = (string) DB::table('standards')->where('id', $class->standard_id)->value('name');
        $academicYearId = (int) $academic->academic_year_id;

        DB::table('attendances')->insert([
            'school_id' => $owner->school_id, 'academic_year_id' => $academicYearId,
            'standardLink_id' => $class->id, 'user_id' => $academic->student_id,
            'date' => now(), 'session' => 'forenoon', 'status' => 1,
            'recorded_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('tagore_fee_obligations')->insert([
            'student_id' => $academic->student_id, 'institution_id' => $institution->id,
            'due_date' => today()->subDay()->toDateString(), 'gross_amount' => 9876543.21,
            'discount_amount' => 0, 'concession_amount' => 0, 'net_amount' => 9876543.21,
            'paid_amount' => 0, 'outstanding_amount' => 9876543.21, 'status' => 'overdue',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $eventTitle = 'Dashboard parity event ' . bin2hex(random_bytes(3));
        DB::table('events')->insert([
            'school_id' => $owner->school_id, 'academic_year_id' => $academicYearId,
            'standard_id' => null, 'batch' => '2026-27', 'select_type' => 'school',
            'title' => $eventTitle, 'description' => 'Dashboard acceptance event',
            'repeats' => 0, 'freq' => 0, 'location' => 'Main campus',
            'category' => 'education', 'organised_by' => 'Tagore', 'color' => '#2563eb',
            'start_date' => now()->addDays(2), 'end_date' => now()->addDays(2)->addHour(),
            'allDay' => 0, 'status' => 'active', 'created_by' => $owner->id,
            'updated_by' => $owner->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        DB::table('tagore_timetable_slots')->insert([
            'institution_id' => $institution->id, 'academic_year_id' => $academicYearId,
            'standard_link_id' => $class->id, 'teacher_id' => $teacher->id,
            'subject_id' => null, 'room' => 'Dashboard QA Room',
            'day_of_week' => now()->dayOfWeekIso, 'period_no' => 15,
            'starts_at' => '15:00:00', 'ends_at' => '15:45:00',
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($owner)->get(route('tagore.dashboard'))
            ->assertOk()->assertSee('Live school operations')
            ->assertSee('Class-wise attendance today')->assertSee($className)
            ->assertSee('Top outstanding fee balances')->assertSee($academic->student_name)
            ->assertSee('₹9,876,543')->assertSee("Today's timetable", false)
            ->assertSee('Dashboard QA Room')->assertSee('Upcoming campus events')
            ->assertSee($eventTitle)
            ->assertSee('Live feed')
            ->assertSee('View event & media');
    }

    public function test_dashboard_renders_real_fee_admission_and_academic_trends_with_role_gating(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $studentId=(int)DB::table('student_academics as sa')->join('users as u','u.id','=','sa.user_id')
            ->where('u.school_id',$owner->school_id)->where('u.usergroup_id',6)
            ->whereNull('u.deleted_at')->whereNull('sa.deleted_at')->value('u.id');
        $student=User::query()->findOrFail($studentId);
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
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
            ->assertSee('2 of 4 planned sessions completed')->assertSee('2 / 4 sessions')->assertSee('₹1,250');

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

    public function test_owner_command_centre_exposes_source_backed_run_rate_and_operational_risk_signals(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $student=User::query()->where('school_id',$owner->school_id)->where('usergroup_id',6)
            ->whereNull('deleted_at')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)
            ->where('status','active')->whereNull('deleted_at')->firstOrFail();
        $ownerRoleId=(int)DB::table('tagore_roles')->where('code','OWNER')->value('id');
        $ownerAssignment=DB::table('tagore_user_roles')->where('user_id',$owner->id)->where('role_id',$ownerRoleId)->first();
        if($ownerAssignment) {
            DB::table('tagore_user_roles')->where('id',$ownerAssignment->id)->update(['institution_id'=>null,'status'=>'active','updated_at'=>now()]);
        } else {
            DB::table('tagore_user_roles')->insert([
                'user_id'=>$owner->id,'role_id'=>$ownerRoleId,'institution_id'=>null,
                'status'=>'active','created_at'=>now(),'updated_at'=>now(),
            ]);
        }
        $this->assertTrue(DB::table('tagore_user_roles')->where('user_id',$owner->id)->where('role_id',$ownerRoleId)
            ->whereNull('institution_id')->where('status','active')->exists());

        DB::table('tagore_payments')->insert([
            'student_id'=>$student->id,'parent_user_id'=>null,'institution_id'=>$institution->id,
            'amount'=>300,'currency'=>'INR','status'=>'success','paid_at'=>now(),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $paymentId=(int)DB::table('tagore_payments')->where('student_id',$student->id)
            ->where('institution_id',$institution->id)->orderByDesc('id')->value('id');
        DB::table('tagore_payment_refund_requests')->insert([
            'payment_id'=>$paymentId,'institution_id'=>$institution->id,'amount'=>50,
            'reason'=>'Dashboard net collection forecast fixture','status'=>'approved',
            'requested_by'=>$owner->id,'decided_by'=>$owner->id,
            'refund_reference'=>'QA-DASH-REFUND-'.bin2hex(random_bytes(3)),
            'refund_date'=>today()->toDateString(),'decided_at'=>now(),
            'created_at'=>now(),'updated_at'=>now(),
        ]);

        DB::table('tagore_fee_obligations')->insert([
            'student_id'=>$student->id,'institution_id'=>$institution->id,'due_date'=>today()->subDays(40)->toDateString(),
            'gross_amount'=>500,'discount_amount'=>0,'concession_amount'=>0,'net_amount'=>500,
            'paid_amount'=>0,'outstanding_amount'=>500,'status'=>'overdue',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $leadId=DB::table('tagore_admission_leads')->insertGetId([
            'institution_id'=>$institution->id,'lead_no'=>'DASH-RISK-'.bin2hex(random_bytes(3)),
            'student_name'=>'Dashboard Risk Applicant','parent_name'=>'Risk Parent','mobile'=>'9000000088',
            'status'=>'follow_up','assigned_to'=>$owner->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('tagore_admission_activities')->insert([
            'lead_id'=>$leadId,'user_id'=>$owner->id,'type'=>'call','notes'=>'Overdue follow-up fixture',
            'scheduled_at'=>now()->subDay(),'completed_at'=>null,'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('tagore_hostel_mess_stock_items')->insert([
            'institution_id'=>$institution->id,'name'=>'Dashboard risk rice '.bin2hex(random_bytes(3)),
            'unit'=>'kg','quantity'=>2,'reorder_level'=>5,'unit_cost'=>20,'status'=>'active',
            'created_at'=>now(),'updated_at'=>now(),
        ]);

        $activeInstitutionIds=DB::table('tagore_institutions')->where('status','active')->whereNull('deleted_at')->pluck('id');
        $refundTotals=DB::table('tagore_payment_refund_requests')->where('status','approved')
            ->groupBy('payment_id')->selectRaw('payment_id, SUM(amount) as refunded_amount');
        $netPayments=DB::table('tagore_payments as p')
            ->leftJoinSub($refundTotals,'refund_totals',fn($join)=>$join->on('refund_totals.payment_id','=','p.id'))
            ->whereIn('p.institution_id',$activeInstitutionIds)->whereIn('p.status',['success','partially_refunded'])
            ->whereNotNull('p.paid_at');
        $trailing=round((float)(clone $netPayments)->whereBetween('p.paid_at',[now()->subDays(29)->startOfDay(),now()->endOfDay()])
            ->sum(DB::raw('p.amount - COALESCE(refund_totals.refunded_amount,0)')),2);
        $monthToDate=round((float)(clone $netPayments)->whereBetween('p.paid_at',[now()->startOfMonth(),now()->endOfDay()])
            ->sum(DB::raw('p.amount - COALESCE(refund_totals.refunded_amount,0)')),2);
        $daysRemaining=max(0,(int)now()->daysInMonth-(int)now()->day);
        $expectedProjection=round($monthToDate+(round($trailing/30,2)*$daysRemaining),2);
        $expectedArrears=round((float)DB::table('tagore_fee_obligations')->whereIn('institution_id',$activeInstitutionIds)
            ->where('outstanding_amount','>',0)->whereNotNull('due_date')
            ->whereDate('due_date','<=',today()->subDays(30)->toDateString())->sum('outstanding_amount'),2);
        $expectedOverdueFollowups=DB::table('tagore_admission_activities as a')
            ->join('tagore_admission_leads as l','l.id','=','a.lead_id')->whereIn('l.institution_id',$activeInstitutionIds)
            ->whereNotNull('a.scheduled_at')->where('a.scheduled_at','<',now())->whereNull('a.completed_at')->count();
        $expectedLowStock=DB::table('tagore_hostel_mess_stock_items')->whereIn('institution_id',$activeInstitutionIds)
            ->where('status','active')->where('reorder_level','>',0)->whereColumn('quantity','<=','reorder_level')->count();
        $this->actingAs($owner)->get(route('tagore.dashboard'))
            ->assertOk()->assertSee('Forward-looking operations signals')
            ->assertSee('Month-end collection run-rate')
            ->assertSee(number_format($expectedProjection,0))
            ->assertSee('Fees overdue 30+ days')
            ->assertSee('₹'.number_format($expectedArrears,0))
            ->assertSee('Overdue admission follow-ups')
            ->assertSee(number_format($expectedOverdueFollowups))
            ->assertSee('Mess stock at / below reorder')
            ->assertSee(number_format($expectedLowStock))
            ->assertSee('Refunds are deducted');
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
        $response->assertOk()->assertSee('Ecosystem hub')->assertSee('Fee outstanding')->assertSee('Admissions pipeline');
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
