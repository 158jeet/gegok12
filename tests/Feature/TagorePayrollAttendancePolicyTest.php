<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagorePayrollAttendancePolicyTest extends TestCase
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

    public function test_approved_policy_drives_attendance_proration_and_independent_payroll_approval(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $accountant = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 8,
            'name' => 'QA Payroll Accountant',
        ]);
        $accountsRoleId = (int) DB::table('tagore_roles')->where('code', 'ACCOUNTS')->value('id');
        DB::table('tagore_user_roles')->insert([
            'user_id' => $accountant->id, 'role_id' => $accountsRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $employee = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 5,
            'name' => 'QA Payroll Employee',
        ]);
        $academicYearId = (int) DB::table('academic_years')->where('school_id', $institution->school_id)
            ->where('status', 1)->whereNull('deleted_at')->value('id');
        $this->assertGreaterThan(0, $academicYearId);

        $this->actingAs($owner)->post(route('tagore.payroll.policy.store'), [
            'institution_id' => $institution->id,
            'effective_from' => '2026-01-01',
            'pf_rate' => 10,
            'pf_wage_cap' => 20000,
            'esi_rate' => 1,
            'esi_wage_limit' => 30000,
            'attendance_proration_default' => 1,
            'notes' => 'QA policy for attendance-linked payroll',
        ])->assertRedirect()->assertSessionHas('success');
        $policy = DB::table('tagore_payroll_policies')->where('institution_id', $institution->id)->firstOrFail();
        $this->actingAs($owner)->patch(route('tagore.payroll.policy.approve', $policy->id))->assertForbidden();
        $this->actingAs($accountant)->patch(route('tagore.payroll.policy.approve', $policy->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_payroll_policies', ['id' => $policy->id, 'status' => 'approved', 'approved_by' => $accountant->id]);

        foreach ([
            ['2026-11-02', 'present', 480],
            ['2026-11-03', 'half_day', 240],
        ] as [$date, $status, $minutes]) {
            DB::table('tagore_employee_attendance')->insert([
                'institution_id' => $institution->id,
                'school_id' => $institution->school_id,
                'employee_id' => $employee->id,
                'attendance_date' => $date,
                'check_in_at' => $date.' 08:00:00',
                'check_out_at' => $date.' '.($status === 'present' ? '16:00:00' : '12:00:00'),
                'work_minutes' => $minutes,
                'status' => $status,
                'source' => 'manual',
                'approved_by' => $accountant->id,
                'approved_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $employeesJson = json_encode([[
            'employee_id' => $employee->id,
            'basic_salary' => 20000,
            'allowances' => ['HRA' => 4000],
            'tds' => 500,
            'other_deductions' => 100,
        ]]);
        $this->actingAs($owner)->post(route('tagore.payroll.generate'), [
            'institution_id' => $institution->id,
            'month' => '2026-11',
            'employees_json' => $employeesJson,
        ])->assertRedirect()->assertSessionHas('success');

        $run = DB::table('tagore_payroll_runs')->where('institution_id', $institution->id)->where('month', '2026-11')->firstOrFail();
        $item = DB::table('tagore_payroll_items')->where('payroll_run_id', $run->id)->where('employee_id', $employee->id)->firstOrFail();
        $this->assertEquals(20000, (float) $item->contract_basic_salary);
        $this->assertEquals(15000, (float) $item->basic_salary);
        $this->assertEquals(1.5, (float) $item->attendance_days);
        $this->assertSame(2, (int) $item->working_days);
        $this->assertEquals(0.75, (float) $item->attendance_ratio);
        $this->assertEquals(18000, (float) $item->gross_amount);
        $this->assertEquals(1500, (float) $item->pf_amount);
        $this->assertEquals(180, (float) $item->esi_amount);
        $this->assertEquals(15720, (float) $item->net_amount);
        $snapshot = json_decode($item->attendance_snapshot_json, true);
        $this->assertTrue($snapshot['proration_applied']);

        $this->actingAs($owner)->patch(route('tagore.payroll.approve', $run->id))->assertForbidden();
        $this->actingAs($accountant)->patch(route('tagore.payroll.approve', $run->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->actingAs($accountant)->patch(route('tagore.payroll.paid', $run->id))
            ->assertRedirect()->assertSessionHas('success');
        $closer = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 8,
            'name' => 'QA Independent Payroll Closer',
        ]);
        DB::table('tagore_user_roles')->insert([
            'user_id' => $closer->id, 'role_id' => $accountsRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($closer)->patch(route('tagore.payroll.close', $run->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_payroll_runs', ['id' => $run->id, 'status' => 'closed', 'closed_by' => $closer->id]);
        $this->actingAs($employee)->get(route('tagore.payroll.my-payslips'))
            ->assertOk()->assertSee('2026-11')->assertSee('15,720.00');
    }
}
