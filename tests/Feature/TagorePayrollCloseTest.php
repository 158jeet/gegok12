<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\PayrollService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagorePayrollCloseTest extends TestCase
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

    private function runFixture(string $status = 'paid', string $itemStatus = 'paid'): array
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $accounts = User::query()->where('email', 'accounts@tagore-demo.local')->first()
            ?: User::factory()->create(['school_id' => $owner->school_id, 'usergroup_id' => 8]);
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $month = sprintf('%04d-01', 1900 + DB::table('tagore_payroll_runs')->count());
        $runId = DB::table('tagore_payroll_runs')->insertGetId([
            'institution_id' => $institution->id, 'month' => $month, 'status' => $status,
            'gross_total' => 30000, 'deduction_total' => 3000, 'net_total' => 27000,
            'generated_by' => $owner->id, 'approved_by' => $teacher->id,
            'approved_at' => now(), 'paid_at' => $status === 'paid' ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_payroll_items')->insert([
            'payroll_run_id' => $runId, 'employee_id' => $teacher->id,
            'basic_salary' => 30000, 'gross_amount' => 30000, 'pf_amount' => 1800,
            'esi_amount' => 0, 'tds_amount' => 1200, 'other_deductions' => 0,
            'net_amount' => 27000, 'payslip_no' => 'CLOSE-'.bin2hex(random_bytes(5)),
            'status' => $itemStatus, 'paid_at' => $itemStatus === 'paid' ? now() : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return [$runId, $accounts];
    }

    public function test_paid_payroll_can_be_closed_by_an_independent_finance_user(): void
    {
        [$runId, $accounts] = $this->runFixture();
        app(PayrollService::class)->close($runId, $accounts->id);
        $this->assertDatabaseHas('tagore_payroll_runs', [
            'id' => $runId, 'status' => 'closed', 'closed_by' => $accounts->id,
        ]);
        $this->assertNotNull(DB::table('tagore_payroll_runs')->where('id', $runId)->value('closed_at'));
    }

    public function test_unpaid_or_unapproved_payroll_cannot_be_closed(): void
    {
        [$unapprovedRun, $accounts] = $this->runFixture('processed', 'processed');
        try {
            app(PayrollService::class)->close($unapprovedRun, $accounts->id);
            $this->fail('A processed payroll run must not be closable.');
        } catch (\Illuminate\Validation\ValidationException $exception) {
            $this->assertArrayHasKey('payroll', $exception->errors());
        }

        [$unpaidRun] = $this->runFixture('paid', 'processed');
        try {
            app(PayrollService::class)->close($unpaidRun, $accounts->id);
            $this->fail('A payroll run with an unpaid payslip must not be closable.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(422, $exception->getStatusCode());
        }
    }

    public function test_payroll_preparer_and_approver_cannot_close_the_same_run(): void
    {
        [$runId] = $this->runFixture();
        $ownerId = (int) DB::table('tagore_payroll_runs')->where('id', $runId)->value('generated_by');
        try {
            app(PayrollService::class)->close($runId, $ownerId);
            $this->fail('The preparer must not close their own payroll run.');
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
            $this->assertSame(403, $exception->getStatusCode());
        }
    }
}
