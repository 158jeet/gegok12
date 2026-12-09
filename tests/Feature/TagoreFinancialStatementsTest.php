<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreFinancialStatementsTest extends TestCase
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

    public function test_financial_statement_link_is_hidden_from_non_finance_roles(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $teacherRoleId = (int) DB::table('tagore_roles')->where('code', 'TEACHER')->value('id');

        DB::table('tagore_user_roles')->insertOrIgnore([
            'user_id' => $teacher->id, 'role_id' => $teacherRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($teacher)->get(route('tagore.parity-workflows.index'))
            ->assertOk()->assertDontSee('Open financial statements');
        $this->actingAs($owner)->get(route('tagore.parity-workflows.index'))
            ->assertOk()->assertSee('Open financial statements');
    }

    public function test_formal_statements_include_posted_entries_and_exclude_drafts(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();

        $cashId = DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id' => $institution->id, 'code' => 'QA-CASH-'.bin2hex(random_bytes(3)),
            'name' => 'Cash at Bank QA', 'account_type' => 'asset', 'normal_balance' => 'debit',
            'parent_id' => null, 'opening_balance' => 0, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $incomeId = DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id' => $institution->id, 'code' => 'QA-INCOME-'.bin2hex(random_bytes(3)),
            'name' => 'Tuition Income QA', 'account_type' => 'income', 'normal_balance' => 'credit',
            'parent_id' => null, 'opening_balance' => 0, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $postedId = DB::table('tagore_finance_journals')->insertGetId([
            'institution_id' => $institution->id, 'voucher_no' => 'QA-POSTED-'.bin2hex(random_bytes(4)),
            'voucher_type' => 'receipt', 'entry_date' => today()->toDateString(),
            'narration' => 'Posted receipt for financial statement test', 'status' => 'posted',
            'reversal_of' => null, 'created_by' => $owner->id, 'posted_by' => $owner->id,
            'posted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_finance_journal_lines')->insert([
            ['journal_id' => $postedId, 'account_id' => $cashId, 'line_memo' => 'Bank receipt', 'debit' => 1000, 'credit' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['journal_id' => $postedId, 'account_id' => $incomeId, 'line_memo' => 'Tuition income', 'debit' => 0, 'credit' => 1000, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $draftId = DB::table('tagore_finance_journals')->insertGetId([
            'institution_id' => $institution->id, 'voucher_no' => 'QA-DRAFT-'.bin2hex(random_bytes(4)),
            'voucher_type' => 'receipt', 'entry_date' => today()->toDateString(),
            'narration' => 'Draft receipt must not appear in statements', 'status' => 'draft',
            'reversal_of' => null, 'created_by' => $owner->id, 'posted_by' => null,
            'posted_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_finance_journal_lines')->insert([
            ['journal_id' => $draftId, 'account_id' => $cashId, 'line_memo' => 'Draft cash', 'debit' => 500, 'credit' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['journal_id' => $draftId, 'account_id' => $incomeId, 'line_memo' => 'Draft income', 'debit' => 0, 'credit' => 500, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs($owner)->get(route('tagore.parity-workflows.finance.statements', [
            'institution_id' => $institution->id,
            'from' => today()->toDateString(),
            'to' => today()->toDateString(),
        ]))->assertOk()
            ->assertViewHas('cashFlowComplete', false)
            ->assertViewHas('cashFlowUnclassified', 1000.0);

        $this->actingAs($owner)->patch(route('tagore.parity-workflows.finance.accounts.cash-flow-activity', $incomeId), [
            'cash_flow_activity' => 'operating',
        ])->assertRedirect();
        $this->assertDatabaseHas('tagore_finance_accounts', [
            'id' => $incomeId, 'cash_flow_activity' => 'operating', 'cash_flow_activity_updated_by' => $owner->id,
        ]);
        $this->assertDatabaseHas('tagore_finance_account_classification_events', [
            'institution_id' => $institution->id, 'account_id' => $incomeId,
            'previous_activity' => null, 'new_activity' => 'operating', 'changed_by' => $owner->id,
        ]);

        $this->actingAs($owner)->get(route('tagore.parity-workflows.finance.statements', [
            'institution_id' => $institution->id,
            'from' => today()->toDateString(),
            'to' => today()->toDateString(),
        ]))->assertOk()->assertSee('Income & expenditure statement', false)->assertSee('Balance sheet')
            ->assertViewHas('incomeTotal', 1000.0)
            ->assertViewHas('expenseTotal', 0.0)
            ->assertViewHas('netSurplus', 1000.0)
            ->assertViewHas('assetTotal', 1000.0)
            ->assertViewHas('equityIncludingSurplus', 1000.0)
            ->assertViewHas('balanceDifference', 0.0)
            ->assertViewHas('trialDebit', 1000.0)
            ->assertViewHas('trialCredit', 1000.0)
            ->assertViewHas('cashClosing', 1000.0)
            ->assertViewHas('cashFlowComplete', true)
            ->assertViewHas('cashFlowDifference', 0.0)
            ->assertViewHas('cashFlowRows', fn ($rows) => $rows['operating'] === 1000.0 && $rows['unclassified'] === 0.0)
            ->assertSee('Cash flow statement', false);
    }
}
