<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreParityCompletionWorkflowTest extends TestCase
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

    private function ownerAndInstitution(): array
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)->where('status', 'active')->firstOrFail();
        return [$owner, $institution];
    }

    private function createAccount(int $institutionId, string $code, string $accountType = 'asset', string $normalBalance = 'debit'): int
    {
        return (int) DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id'=>$institutionId,'code'=>$code,'name'=>'QA '.$code,'account_type'=>$accountType,
            'normal_balance'=>$normalBalance,'opening_balance'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    public function test_finance_journal_requires_equal_debits_and_credits_and_posted_entries_reverse_without_mutating_lines(): void
    {
        [$owner,$institution]=$this->ownerAndInstitution();
        $debit=$this->createAccount((int)$institution->id,'QA-CASH-'.bin2hex(random_bytes(3)));
        $credit=$this->createAccount((int)$institution->id,'QA-REVENUE-'.bin2hex(random_bytes(3)));

        $this->actingAs($owner)->post(route('tagore.parity-workflows.finance.journals.store'),[
            'institution_id'=>$institution->id,'entry_date'=>today()->toDateString(),'voucher_type'=>'journal','narration'=>'QA balanced entry',
            'lines'=>[
                ['account_id'=>$debit,'debit'=>100,'credit'=>0],
                ['account_id'=>$credit,'debit'=>0,'credit'=>100],
            ],
        ])->assertRedirect()->assertSessionHas('success');
        $journal=DB::table('tagore_finance_journals')->where('institution_id',$institution->id)->where('narration','QA balanced entry')->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.parity-workflows.finance.journals.store'),[
            'institution_id'=>$institution->id,'entry_date'=>today()->toDateString(),'voucher_type'=>'journal','narration'=>'QA unbalanced entry',
            'lines'=>[
                ['account_id'=>$debit,'debit'=>100,'credit'=>0],
                ['account_id'=>$credit,'debit'=>0,'credit'=>90],
            ],
        ])->assertSessionHasErrors('lines');
        $this->assertDatabaseMissing('tagore_finance_journals',['narration'=>'QA unbalanced entry']);

        $this->actingAs($owner)->patch(route('tagore.parity-workflows.finance.journals.post',$journal->id))
            ->assertRedirect()->assertSessionHas('success');
        $originalLines=DB::table('tagore_finance_journal_lines')->where('journal_id',$journal->id)->get();
        $this->assertDatabaseHas('tagore_finance_journals',['id'=>$journal->id,'status'=>'posted','posted_by'=>$owner->id]);

        $this->actingAs($owner)->post(route('tagore.parity-workflows.finance.journals.reverse',$journal->id))
            ->assertRedirect()->assertSessionHas('success');
        $reversal=DB::table('tagore_finance_journals')->where('reversal_of',$journal->id)->firstOrFail();
        $this->assertDatabaseHas('tagore_finance_journals',['id'=>$journal->id,'status'=>'reversed']);
        $reversalLines=DB::table('tagore_finance_journal_lines')->where('journal_id',$reversal->id)->get();
        $this->assertCount($originalLines->count(),$reversalLines);
        foreach($originalLines as $line){
            $this->assertDatabaseHas('tagore_finance_journal_lines',[
                'journal_id'=>$reversal->id,'account_id'=>$line->account_id,'debit'=>$line->credit,'credit'=>$line->debit,
            ]);
        }
        $this->actingAs($owner)->post(route('tagore.parity-workflows.finance.journals.reverse',$journal->id))->assertStatus(422);
    }

    public function test_closed_finance_period_blocks_new_journal_posting(): void
    {
        [$owner,$institution]=$this->ownerAndInstitution();
        $debit=$this->createAccount((int)$institution->id,'QA-DR-'.bin2hex(random_bytes(3)));
        $credit=$this->createAccount((int)$institution->id,'QA-CR-'.bin2hex(random_bytes(3)));
        $periodId=DB::table('tagore_finance_periods')->insertGetId([
            'institution_id'=>$institution->id,'starts_on'=>today()->startOfMonth()->toDateString(),
            'ends_on'=>today()->endOfMonth()->toDateString(),'status'=>'closed','closed_by'=>$owner->id,
            'closed_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
        ]);
        $journalId=DB::table('tagore_finance_journals')->insertGetId([
            'institution_id'=>$institution->id,'voucher_no'=>'QA-CLOSED-'.bin2hex(random_bytes(3)),
            'voucher_type'=>'journal','entry_date'=>today()->toDateString(),'narration'=>'QA closed-period posting',
            'status'=>'draft','created_by'=>$owner->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('tagore_finance_journal_lines')->insert([
            ['journal_id'=>$journalId,'account_id'=>$debit,'debit'=>10,'credit'=>0,'created_at'=>now(),'updated_at'=>now()],
            ['journal_id'=>$journalId,'account_id'=>$credit,'debit'=>0,'credit'=>10,'created_at'=>now(),'updated_at'=>now()],
        ]);
        $this->actingAs($owner)->patch(route('tagore.parity-workflows.finance.journals.post',$journalId))->assertStatus(422);
        $this->assertDatabaseHas('tagore_finance_journals',['id'=>$journalId,'status'=>'draft']);
        $this->assertDatabaseHas('tagore_finance_periods',['id'=>$periodId,'status'=>'closed']);
    }

    public function test_finance_period_cannot_close_with_unreconciled_bank_statement_lines(): void
    {
        [$owner,$institution]=$this->ownerAndInstitution();
        $accountId=$this->createAccount((int)$institution->id,'QA-RECON-'.bin2hex(random_bytes(3)));
        $periodId=DB::table('tagore_finance_periods')->insertGetId([
            'institution_id'=>$institution->id,'starts_on'=>today()->startOfMonth()->toDateString(),
            'ends_on'=>today()->endOfMonth()->toDateString(),'status'=>'open',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('tagore_finance_bank_statement_lines')->insert([
            'institution_id'=>$institution->id,'account_id'=>$accountId,'bank_reference'=>'QA-UNMATCHED-'.bin2hex(random_bytes(3)),
            'transaction_date'=>today()->toDateString(),'amount'=>25,'direction'=>'debit','description'=>'Unmatched QA statement line',
            'status'=>'unmatched','imported_by'=>$owner->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($owner)->patch(route('tagore.parity-workflows.finance.periods.close',$periodId))
            ->assertStatus(422);
        $this->assertDatabaseHas('tagore_finance_periods',['id'=>$periodId,'status'=>'open']);
    }

    public function test_budget_requires_independent_approval_and_tally_export_contains_posted_ledger_lines(): void
    {
        [$owner,$institution]=$this->ownerAndInstitution();
        $accountsUserId=DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('ur.institution_id',$institution->id)->where('ur.status','active')->where('r.status','active')
            ->where('ur.user_id','!=',$owner->id)->where('r.code','ACCOUNTS')->value('ur.user_id');
        $this->assertNotNull($accountsUserId,'Seeded institution must have an Accounts user for independent budget approval.');
        $accountsUser=User::query()->findOrFail($accountsUserId);
        $debit=$this->createAccount((int)$institution->id,'QA-BUDGET-'.bin2hex(random_bytes(3)));
        $credit=$this->createAccount((int)$institution->id,'QA-OFFSET-'.bin2hex(random_bytes(3)));
        $this->actingAs($owner)->post(route('tagore.parity-workflows.finance.journals.store'),[
            'institution_id'=>$institution->id,'entry_date'=>today()->toDateString(),'voucher_type'=>'journal','narration'=>'QA budget actual',
            'lines'=>[['account_id'=>$debit,'debit'=>100,'credit'=>0],['account_id'=>$credit,'debit'=>0,'credit'=>100]],
        ])->assertRedirect();
        $journal=DB::table('tagore_finance_journals')->where('narration','QA budget actual')->firstOrFail();
        $this->actingAs($owner)->patch(route('tagore.parity-workflows.finance.journals.post',$journal->id))->assertRedirect();

        $start=today()->startOfMonth()->toDateString();
        $end=today()->endOfMonth()->toDateString();
        $this->actingAs($accountsUser)->post(route('tagore.parity-workflows.finance.budgets.store'),[
            'institution_id'=>$institution->id,'account_id'=>$debit,'fiscal_year'=>now()->format('Y').'-'.now()->addYear()->format('y'),
            'period_start'=>$start,'period_end'=>$end,'budget_amount'=>150,'notes'=>'QA approved budget',
        ])->assertRedirect()->assertSessionHas('success');
        $budget=DB::table('tagore_finance_budgets')->where('institution_id',$institution->id)->where('account_id',$debit)->firstOrFail();
        $this->actingAs($accountsUser)->patch(route('tagore.parity-workflows.finance.budgets.decision',$budget->id),[
            'decision'=>'approved','approval_note'=>'Self approval must be rejected.',
        ])->assertStatus(403);
        $this->actingAs($owner)->patch(route('tagore.parity-workflows.finance.budgets.decision',$budget->id),[
            'decision'=>'approved','approval_note'=>'Independent owner review complete.',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_finance_budgets',['id'=>$budget->id,'status'=>'approved','approved_by'=>$owner->id]);
        $this->actingAs($owner)->get(route('tagore.parity-workflows.index'))->assertOk()->assertSee('Budget control and variance')->assertSee('QA-BUDGET')->assertSee('100.00');

        $response=$this->actingAs($owner)->get(route('tagore.parity-workflows.finance.tally-export',[
            'institution_id'=>$institution->id,'from'=>$start,'to'=>$end,
        ]))->assertOk()->assertDownload('tagore-tally-ledger-'.$institution->id.'-'.$start.'-'.$end.'.csv');
        $csv=$response->streamedContent();
        $this->assertStringContainsString('QA budget actual',$csv);
        $this->assertStringContainsString('QA-BUDGET',$csv);
    }

    public function test_mess_stock_movements_are_scoped_and_cannot_drive_inventory_negative(): void
    {
        [$owner,$institution]=$this->ownerAndInstitution();
        $asset=$this->createAccount((int)$institution->id,'QA-MESS-ASSET-'.bin2hex(random_bytes(3)),'asset','debit');
        $payable=$this->createAccount((int)$institution->id,'QA-MESS-PAY-'.bin2hex(random_bytes(3)),'liability','credit');
        $adjustment=$this->createAccount((int)$institution->id,'QA-MESS-ADJ-'.bin2hex(random_bytes(3)),'expense','debit');
        DB::table('tagore_inventory_finance_mappings')->updateOrInsert(
            ['institution_id'=>$institution->id],
            ['inventory_asset_account_id'=>$asset,'inventory_payable_account_id'=>$payable,
                'inventory_adjustment_account_id'=>$adjustment,'created_by'=>$owner->id,'updated_by'=>$owner->id,
                'updated_at'=>now(),'created_at'=>now()]
        );
        $this->actingAs($owner)->post(route('tagore.parity-workflows.mess.items.store'),[
            'institution_id'=>$institution->id,'name'=>'QA Rice '.bin2hex(random_bytes(3)),
            'unit'=>'kg','reorder_level'=>5,'unit_cost'=>40,
        ])->assertRedirect()->assertSessionHas('success');
        $item=DB::table('tagore_hostel_mess_stock_items')->where('institution_id',$institution->id)->orderByDesc('id')->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.parity-workflows.mess.movements.store'),[
            'institution_id'=>$institution->id,'stock_item_id'=>$item->id,'movement_type'=>'received','quantity'=>10,'unit_cost'=>40,
        ])->assertRedirect()->assertSessionHas('success');
        $this->actingAs($owner)->post(route('tagore.parity-workflows.mess.movements.store'),[
            'institution_id'=>$institution->id,'stock_item_id'=>$item->id,'movement_type'=>'wastage','quantity'=>11,
        ])->assertStatus(422);
        $this->assertDatabaseHas('tagore_hostel_mess_stock_items',['id'=>$item->id,'quantity'=>'10.000']);
        $this->assertSame(1,DB::table('tagore_hostel_mess_stock_movements')->where('stock_item_id',$item->id)->count());
    }

    public function test_asset_depreciation_posts_balanced_finance_journal_and_is_idempotent_for_same_month(): void
    {
        [$owner,$institution]=$this->ownerAndInstitution();
        $expenseAccount=$this->createAccount((int)$institution->id,'QA-DEP-EXP-'.bin2hex(random_bytes(3)),'expense','debit');
        $accumulatedAccount=$this->createAccount((int)$institution->id,'QA-DEP-ACC-'.bin2hex(random_bytes(3)),'asset','credit');
        $assetId=DB::table('tagore_assets')->insertGetId([
            'institution_id'=>$institution->id,'asset_tag'=>'QA-ASSET-'.bin2hex(random_bytes(3)),
            'name'=>'QA Laptop','category'=>'IT','purchase_date'=>today()->startOfMonth()->toDateString(),
            'cost'=>1200,'department'=>'QA','assigned_to'=>null,'status'=>'active',
            'serial_no'=>'QA-SERIAL','useful_life_months'=>12,'salvage_value'=>0,
            'depreciation_method'=>'straight_line','accumulated_depreciation'=>0,
            'depreciation_expense_account_id'=>$expenseAccount,
            'accumulated_depreciation_account_id'=>$accumulatedAccount,
            'last_depreciated_on'=>null,'disposed_at'=>null,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($owner)->post(route('tagore.parity-workflows.assets.depreciate'),[
            'institution_id'=>$institution->id,'through_date'=>today()->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');
        $asset=DB::table('tagore_assets')->where('id',$assetId)->firstOrFail();
        $this->assertEquals(100.00,(float)$asset->accumulated_depreciation);

        $journal=DB::table('tagore_finance_journals')
            ->where('source_key','asset-depreciation:'.$institution->id.':'.today()->format('Y-m'))
            ->firstOrFail();
        $this->assertSame('posted',$journal->status);
        $this->assertDatabaseHas('tagore_finance_journal_lines',[
            'journal_id'=>$journal->id,'account_id'=>$expenseAccount,'debit'=>'100.00','credit'=>'0.00',
        ]);
        $this->assertDatabaseHas('tagore_finance_journal_lines',[
            'journal_id'=>$journal->id,'account_id'=>$accumulatedAccount,'debit'=>'0.00','credit'=>'100.00',
        ]);

        $this->actingAs($owner)->post(route('tagore.parity-workflows.assets.depreciate'),[
            'institution_id'=>$institution->id,'through_date'=>today()->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1,DB::table('tagore_asset_events')->where('asset_id',$assetId)->where('event_type','depreciation')->count());
        $this->assertSame(1,DB::table('tagore_finance_journals')->where('source_key','asset-depreciation:'.$institution->id.':'.today()->format('Y-m'))->count());
    }

    public function test_depreciation_mapping_failure_rolls_back_the_entire_institution_month(): void
    {
        [$owner,$institution]=$this->ownerAndInstitution();
        $expenseAccount=$this->createAccount((int)$institution->id,'QA-DEP-ROLLBACK-EXP-'.bin2hex(random_bytes(3)),'expense','debit');
        $accumulatedAccount=$this->createAccount((int)$institution->id,'QA-DEP-ROLLBACK-ACC-'.bin2hex(random_bytes(3)),'asset','credit');
        $assetIds=[];
        foreach ([true,false] as $mapped) {
            $assetIds[]=DB::table('tagore_assets')->insertGetId([
                'institution_id'=>$institution->id,'asset_tag'=>'QA-ASSET-'.bin2hex(random_bytes(3)),
                'name'=>'QA Depreciation Asset','category'=>'IT','purchase_date'=>today()->startOfMonth()->toDateString(),
                'cost'=>1200,'department'=>'QA','assigned_to'=>null,'status'=>'active',
                'serial_no'=>null,'useful_life_months'=>12,'salvage_value'=>0,
                'depreciation_method'=>'straight_line','accumulated_depreciation'=>0,
                'depreciation_expense_account_id'=>$mapped ? $expenseAccount : null,
                'accumulated_depreciation_account_id'=>$mapped ? $accumulatedAccount : null,
                'last_depreciated_on'=>null,'disposed_at'=>null,'created_at'=>now(),'updated_at'=>now(),
            ]);
        }

        $this->actingAs($owner)->post(route('tagore.parity-workflows.assets.depreciate'),[
            'institution_id'=>$institution->id,'through_date'=>today()->toDateString(),
        ])->assertRedirect()->assertSessionHasErrors('assets');

        foreach ($assetIds as $assetId) {
            $this->assertDatabaseHas('tagore_assets',['id'=>$assetId,'accumulated_depreciation'=>'0.00']);
            $this->assertDatabaseMissing('tagore_asset_events',['asset_id'=>$assetId,'event_type'=>'depreciation']);
        }
        $this->assertDatabaseMissing('tagore_finance_journals',[
            'source_key'=>'asset-depreciation:'.$institution->id.':'.today()->format('Y-m'),
        ]);
    }

    public function test_bank_statement_line_matches_only_an_equal_posted_journal_line_in_the_same_account(): void
    {
        [$owner,$institution]=$this->ownerAndInstitution();
        $bankAccount=$this->createAccount((int)$institution->id,'QA-BANK-'.bin2hex(random_bytes(3)));
        $offsetAccount=$this->createAccount((int)$institution->id,'QA-OFFSET-'.bin2hex(random_bytes(3)));
        $this->actingAs($owner)->post(route('tagore.parity-workflows.finance.journals.store'),[
            'institution_id'=>$institution->id,'entry_date'=>today()->toDateString(),'voucher_type'=>'receipt','narration'=>'QA bank reconciliation',
            'lines'=>[
                ['account_id'=>$bankAccount,'debit'=>250,'credit'=>0],
                ['account_id'=>$offsetAccount,'debit'=>0,'credit'=>250],
            ],
        ])->assertRedirect();
        $journal=DB::table('tagore_finance_journals')->where('narration','QA bank reconciliation')->firstOrFail();
        $this->actingAs($owner)->patch(route('tagore.parity-workflows.finance.journals.post',$journal->id))->assertRedirect();
        $line=DB::table('tagore_finance_journal_lines')->where('journal_id',$journal->id)->where('account_id',$bankAccount)->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.parity-workflows.finance.bank-lines.store'),[
            'institution_id'=>$institution->id,'account_id'=>$bankAccount,'bank_reference'=>'QA-BANK-REF-'.bin2hex(random_bytes(3)),
            'transaction_date'=>today()->toDateString(),'amount'=>250,'direction'=>'credit','description'=>'QA deposit',
        ])->assertRedirect()->assertSessionHas('success');
        $bankLine=DB::table('tagore_finance_bank_statement_lines')->where('description','QA deposit')->firstOrFail();
        $this->actingAs($owner)->patch(route('tagore.parity-workflows.finance.bank-lines.match',$bankLine->id),[
            'journal_line_id'=>$line->id,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_finance_bank_statement_lines',[
            'id'=>$bankLine->id,'status'=>'matched','matched_journal_id'=>$journal->id,'matched_line_id'=>$line->id,
        ]);
    }

    public function test_parent_library_workspace_exposes_only_the_signed_in_borrowers_records(): void
    {
        [$owner, $institution] = $this->ownerAndInstitution();
        $parent = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 5,
            'name' => 'QA Library Parent',
        ]);
        $otherBorrower = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'QA Other Borrower Secret',
        ]);
        $parentRoleId = (int) DB::table('tagore_roles')->where('code', 'PARENT')->value('id');
        $this->assertGreaterThan(0, $parentRoleId);
        DB::table('tagore_user_roles')->insert([
            'user_id' => $parent->id,
            'role_id' => $parentRoleId,
            'institution_id' => $institution->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $bookId = DB::table('books')->where('school_id', $institution->school_id)->value('id');
        $this->assertNotNull($bookId, 'The demo institution must have at least one catalogue book.');
        DB::table('tagore_library_reservations')->insert([
            [
                'institution_id' => $institution->id, 'book_id' => $bookId, 'user_id' => $parent->id,
                'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
            ],
            [
                'institution_id' => $institution->id, 'book_id' => $bookId, 'user_id' => $otherBorrower->id,
                'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
            ],
        ]);

        $this->actingAs($parent)->get(route('tagore.parity-workflows.index'))
            ->assertOk()
            ->assertSee('QA Library Parent')
            ->assertDontSee('QA Other Borrower Secret')
            ->assertSee('Library reservations');
    }
}
