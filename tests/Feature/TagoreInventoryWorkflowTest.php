<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreInventoryWorkflowTest extends TestCase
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

    private function configureInventoryFinanceMapping(User $owner, int $institutionId): array
    {
        $assetAccountId=DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id'=>$institutionId,'code'=>'QA-INV-ASSET-'.bin2hex(random_bytes(3)),
            'name'=>'QA Inventory Asset','account_type'=>'asset','normal_balance'=>'debit',
            'opening_balance'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $adjustmentAccountId=DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id'=>$institutionId,'code'=>'QA-INV-ADJ-'.bin2hex(random_bytes(3)),
            'name'=>'QA Inventory Adjustment','account_type'=>'expense','normal_balance'=>'debit',
            'opening_balance'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $payableAccountId=DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id'=>$institutionId,'code'=>'QA-INV-PAY-'.bin2hex(random_bytes(3)),
            'name'=>'QA Supplier Payable','account_type'=>'liability','normal_balance'=>'credit',
            'opening_balance'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);

        $this->actingAs($owner)->post(route('tagore.inventory.finance-mapping'),[
            'institution_id'=>$institutionId,
            'inventory_asset_account_id'=>$assetAccountId,
            'inventory_adjustment_account_id'=>$adjustmentAccountId,
            'inventory_payable_account_id'=>$payableAccountId,
        ])->assertRedirect()->assertSessionHas('success');

        return [$assetAccountId,$adjustmentAccountId,$payableAccountId];
    }

    public function test_goods_receipts_support_partial_receipt_idempotency_and_weighted_average_valuation(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        [$assetAccountId,$adjustmentAccountId,$payableAccountId]=$this->configureInventoryFinanceMapping($owner,(int)$institution->id);
        $vendorId = DB::table('tagore_inventory_vendors')->insertGetId([
            'institution_id' => $institution->id,
            'name' => 'QA GRN Vendor',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $itemId = DB::table('tagore_inventory_items')->insertGetId([
            'institution_id' => $institution->id,
            'name' => 'QA GRN Paper',
            'sku' => 'QA-GRN-' . bin2hex(random_bytes(3)),
            'category' => 'Stationery',
            'unit' => 'ream',
            'quantity' => 10,
            'reorder_level' => 5,
            'unit_cost' => 10,
            'vendor_id' => $vendorId,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $poId = DB::table('tagore_inventory_purchase_orders')->insertGetId([
            'institution_id' => $institution->id,
            'vendor_id' => $vendorId,
            'po_no' => 'QA-PO-' . bin2hex(random_bytes(4)),
            'order_date' => today()->toDateString(),
            'total_amount' => 200,
            'status' => 'approved',
            'approved_by' => $owner->id,
            'approved_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $poLineId = DB::table('tagore_inventory_purchase_order_items')->insertGetId([
            'purchase_order_id' => $poId,
            'inventory_item_id' => $itemId,
            'ordered_quantity' => 10,
            'received_quantity' => 0,
            'unit_cost' => 20,
            'line_total' => 200,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $firstReceipt = [
            'client_reference' => 'QA-CHALLAN-001',
            'notes' => 'First partial receipt',
            'lines_json' => json_encode([[
                'purchase_order_item_id' => $poLineId,
                'received_quantity' => 4,
                'unit_cost' => 20,
            ]]),
        ];
        $this->actingAs($owner)->patch(route('tagore.inventory.po.receive', $poId), $firstReceipt)
            ->assertRedirect()->assertSessionHas('success');
        $firstGrn = DB::table('tagore_inventory_goods_receipts')->where('client_reference', 'QA-CHALLAN-001')->firstOrFail();
        $item = DB::table('tagore_inventory_items')->where('id', $itemId)->firstOrFail();
        $this->assertEquals(14.000, (float) $item->quantity);
        $this->assertEquals(12.86, (float) $item->unit_cost);
        $this->assertNotNull($firstGrn->finance_journal_id);
        $this->assertDatabaseHas('tagore_finance_journals', ['id'=>$firstGrn->finance_journal_id,'source_key'=>'inventory-grn:'.$firstGrn->id,'status'=>'posted']);
        $firstJournalLines=DB::table('tagore_finance_journal_lines')->where('journal_id',$firstGrn->finance_journal_id)->get()->keyBy('account_id');
        $this->assertEquals(80.00,(float)$firstJournalLines->get($assetAccountId)->debit);
        $this->assertEquals(80.00,(float)$firstJournalLines->get($payableAccountId)->credit);
        $this->assertDatabaseHas('tagore_inventory_purchase_orders', ['id' => $poId, 'status' => 'partial']);
        $this->assertDatabaseHas('tagore_inventory_purchase_order_items', ['id' => $poLineId, 'received_quantity' => '4.000']);

        // A repeated supplier reference is an idempotent replay, not a second stock receipt.
        $this->actingAs($owner)->patch(route('tagore.inventory.po.receive', $poId), $firstReceipt)
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1, DB::table('tagore_inventory_goods_receipts')->where('client_reference', 'QA-CHALLAN-001')->count());
        $this->assertEquals(14.000, (float) DB::table('tagore_inventory_items')->where('id', $itemId)->value('quantity'));

        $this->actingAs($owner)->patch(route('tagore.inventory.po.receive', $poId), [
            'client_reference' => 'QA-CHALLAN-002',
            'notes' => 'Final receipt',
            'lines_json' => json_encode([[
                'purchase_order_item_id' => $poLineId,
                'received_quantity' => 6,
                'unit_cost' => 22,
            ]]),
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_inventory_purchase_orders', ['id' => $poId, 'status' => 'received']);
        $this->assertEquals(20.000, (float) DB::table('tagore_inventory_items')->where('id', $itemId)->value('quantity'));
        $this->assertSame(2, DB::table('tagore_inventory_goods_receipts')->where('purchase_order_id', $poId)->count());
        $this->assertSame(2,DB::table('tagore_finance_journals')->where('institution_id',$institution->id)->where('source_key','like','inventory-grn:%')->count());
        $this->assertSame(2, DB::table('tagore_inventory_goods_receipt_lines')->count());

        $this->actingAs($owner)->get(route('tagore.inventory.index'))
            ->assertOk()->assertViewHas('valuation', fn ($value) => $value > 0);
    }

    public function test_stock_issue_return_and_adjustment_write_signed_quantity_deltas_and_prevent_negative_stock(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $this->configureInventoryFinanceMapping($owner,(int)$institution->id);
        $itemId = DB::table('tagore_inventory_items')->insertGetId([
            'institution_id' => $institution->id,
            'name' => 'QA Issue Return Item',
            'sku' => 'QA-MOVE-' . bin2hex(random_bytes(3)),
            'category' => 'General',
            'unit' => 'pcs',
            'quantity' => 20,
            'reorder_level' => 5,
            'unit_cost' => 15,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        foreach ([['issue', 3, 'Issued to Science Lab'], ['return', 1, 'Returned from Science Lab'], ['adjust', 5, 'Counted balance']] as [$type, $quantity, $notes]) {
            $this->actingAs($owner)->post(route('tagore.inventory.movement'), [
                'institution_id' => $institution->id,
                'item_id' => $itemId,
                'type' => $type,
                'quantity' => $quantity,
                'notes' => $notes,
            ])->assertRedirect()->assertSessionHas('success');
        }

        $this->assertEquals(5.000, (float) DB::table('tagore_inventory_items')->where('id', $itemId)->value('quantity'));
        $this->assertSame(3,DB::table('tagore_inventory_movements')->where('inventory_item_id',$itemId)->whereNotNull('finance_journal_id')->count());
        $this->assertSame(3,DB::table('tagore_finance_journals')->where('source_key','like','inventory-movement:%')->count());
        $this->assertDatabaseHas('tagore_inventory_movements', ['inventory_item_id' => $itemId, 'movement_type' => 'issue', 'quantity' => '3.000']);
        $this->assertDatabaseHas('tagore_inventory_movements', ['inventory_item_id' => $itemId, 'movement_type' => 'return', 'quantity' => '1.000']);
        $this->assertDatabaseHas('tagore_inventory_movements', ['inventory_item_id' => $itemId, 'movement_type' => 'adjust', 'quantity' => '13.000']);

        $this->actingAs($owner)->post(route('tagore.inventory.movement'), [
            'institution_id' => $institution->id,
            'item_id' => $itemId,
            'type' => 'issue',
            'quantity' => 6,
            'notes' => 'Must not over-issue',
        ])->assertSessionHasErrors('stock');
        $this->assertEquals(5.000, (float) DB::table('tagore_inventory_items')->where('id', $itemId)->value('quantity'));
    }

    public function test_stocktake_requires_independent_approval_and_posts_only_the_counted_variance(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $accounts = User::query()->where('email', 'accounts@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        [$assetAccountId,$adjustmentAccountId]=$this->configureInventoryFinanceMapping($owner,(int)$institution->id);
        $itemIds = [];
        foreach ([['Paper', 10, 12], ['Markers', 5, 4]] as [$name, $quantity, $unitCost]) {
            $itemIds[] = DB::table('tagore_inventory_items')->insertGetId([
                'institution_id' => $institution->id, 'name' => 'QA Stocktake '.$name,
                'sku' => 'QA-ST-'.$name.'-'.bin2hex(random_bytes(3)), 'category' => 'QA',
                'unit' => 'pcs', 'quantity' => $quantity, 'reorder_level' => 0,
                'unit_cost' => $unitCost, 'status' => 'active',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $allItems = DB::table('tagore_inventory_items')->where('institution_id', $institution->id)
            ->where('status', 'active')->pluck('quantity', 'id')->all();
        $counts = array_replace($allItems, [$itemIds[0] => 8, $itemIds[1] => 5]);
        $this->actingAs($owner)->post(route('tagore.inventory.stocktakes.store'), [
            'institution_id' => $institution->id, 'reference' => 'QA-STOCKTAKE-'.bin2hex(random_bytes(3)),
            'counted_on' => today()->toDateString(), 'notes' => 'Quarterly physical count',
            'counts' => $counts,
        ])->assertRedirect()->assertSessionHas('success');
        $stocktake = DB::table('tagore_inventory_stocktakes')->where('institution_id', $institution->id)
            ->where('created_by', $owner->id)->orderByDesc('id')->firstOrFail();
        $this->assertDatabaseHas('tagore_inventory_stocktake_lines', [
            'stocktake_id' => $stocktake->id, 'inventory_item_id' => $itemIds[0],
            'expected_quantity' => '10.000', 'counted_quantity' => '8.000', 'variance_quantity' => '-2.000',
        ]);

        $this->actingAs($owner)->patch(route('tagore.inventory.stocktakes.post', $stocktake->id))->assertForbidden();
        $this->actingAs($accounts)->patch(route('tagore.inventory.stocktakes.post', $stocktake->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_inventory_stocktakes', [
            'id' => $stocktake->id, 'status' => 'posted', 'posted_by' => $accounts->id,
        ]);
        $postedStocktake=DB::table('tagore_inventory_stocktakes')->where('id',$stocktake->id)->firstOrFail();
        $this->assertNotNull($postedStocktake->finance_journal_id);
        $this->assertDatabaseHas('tagore_finance_journals',[
            'id'=>$postedStocktake->finance_journal_id,'status'=>'posted','source_key'=>'inventory-stocktake:'.$stocktake->id,
        ]);
        $expectedVariance=abs((float)DB::table('tagore_inventory_stocktake_lines')->where('stocktake_id',$stocktake->id)->sum('variance_value'));
        $journalLines=DB::table('tagore_finance_journal_lines')->where('journal_id',$postedStocktake->finance_journal_id)->get()->keyBy('account_id');
        $this->assertEquals($expectedVariance,(float)$journalLines->get($adjustmentAccountId)->debit);
        $this->assertEquals(0.00,(float)$journalLines->get($adjustmentAccountId)->credit);
        $this->assertEquals(0.00,(float)$journalLines->get($assetAccountId)->debit);
        $this->assertEquals($expectedVariance,(float)$journalLines->get($assetAccountId)->credit);
        $this->assertEquals(8.000, (float) DB::table('tagore_inventory_items')->where('id', $itemIds[0])->value('quantity'));
        $this->assertEquals(5.000, (float) DB::table('tagore_inventory_items')->where('id', $itemIds[1])->value('quantity'));
        $this->assertDatabaseHas('tagore_inventory_movements', [
            'institution_id' => $institution->id, 'inventory_item_id' => $itemIds[0],
            'movement_type' => 'adjust', 'quantity' => '2.000',
            'reference_type' => 'stocktake', 'reference_id' => $stocktake->id,
            'performed_by' => $accounts->id,
        ]);
        $this->assertSame(1, DB::table('tagore_inventory_movements')
            ->where('reference_type', 'stocktake')->where('reference_id', $stocktake->id)->count());
        $this->actingAs($accounts)->patch(route('tagore.inventory.stocktakes.post', $stocktake->id))->assertStatus(422);
        $this->assertSame(1, DB::table('tagore_inventory_movements')
            ->where('reference_type', 'stocktake')->where('reference_id', $stocktake->id)->count());
    }

    public function test_stocktake_refuses_to_overwrite_stock_that_moved_after_the_draft_count(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $accounts = User::query()->where('email', 'accounts@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $this->configureInventoryFinanceMapping($owner,(int)$institution->id);
        $itemId = DB::table('tagore_inventory_items')->insertGetId([
            'institution_id' => $institution->id, 'name' => 'QA Stale Count Item',
            'sku' => 'QA-ST-STALE-'.bin2hex(random_bytes(3)), 'category' => 'QA',
            'unit' => 'pcs', 'quantity' => 10, 'reorder_level' => 0,
            'unit_cost' => 5, 'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $allItems = DB::table('tagore_inventory_items')->where('institution_id', $institution->id)
            ->where('status', 'active')->pluck('quantity', 'id')->all();
        $allItems[$itemId] = 9;
        $this->actingAs($owner)->post(route('tagore.inventory.stocktakes.store'), [
            'institution_id' => $institution->id, 'reference' => 'QA-STALE-'.bin2hex(random_bytes(3)),
            'counted_on' => today()->toDateString(), 'counts' => $allItems,
        ])->assertRedirect()->assertSessionHas('success');
        $stocktake = DB::table('tagore_inventory_stocktakes')->where('institution_id', $institution->id)
            ->where('created_by', $owner->id)->orderByDesc('id')->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.inventory.movement'), [
            'institution_id' => $institution->id, 'item_id' => $itemId,
            'type' => 'issue', 'quantity' => 1, 'notes' => 'Movement after stocktake snapshot',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($accounts)->patch(route('tagore.inventory.stocktakes.post', $stocktake->id))->assertStatus(409);
        $this->assertDatabaseHas('tagore_inventory_stocktakes', ['id' => $stocktake->id, 'status' => 'draft']);
        $this->assertEquals(9.000, (float) DB::table('tagore_inventory_items')->where('id', $itemId)->value('quantity'));
        $this->assertSame(0, DB::table('tagore_inventory_movements')
            ->where('reference_type', 'stocktake')->where('reference_id', $stocktake->id)->count());
    }

    public function test_nonzero_stocktake_variance_cannot_post_without_finance_mapping(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $accounts=User::query()->where('email','accounts@tagore-demo.local')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)
            ->where('status','active')->whereNull('deleted_at')->firstOrFail();
        $itemId=DB::table('tagore_inventory_items')->insertGetId([
            'institution_id'=>$institution->id,'name'=>'QA Unmapped Stocktake Item',
            'sku'=>'QA-UNMAPPED-'.bin2hex(random_bytes(3)),'category'=>'QA','unit'=>'pcs',
            'quantity'=>10,'reorder_level'=>0,'unit_cost'=>5,'status'=>'active',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $counts=DB::table('tagore_inventory_items')->where('institution_id',$institution->id)
            ->where('status','active')->pluck('quantity','id')->all();
        $counts[$itemId]=8;

        $this->actingAs($owner)->post(route('tagore.inventory.stocktakes.store'),[
            'institution_id'=>$institution->id,'reference'=>'QA-UNMAPPED-'.bin2hex(random_bytes(3)),
            'counted_on'=>today()->toDateString(),'counts'=>$counts,
        ])->assertRedirect()->assertSessionHas('success');
        $stocktake=DB::table('tagore_inventory_stocktakes')->where('institution_id',$institution->id)
            ->where('created_by',$owner->id)->orderByDesc('id')->firstOrFail();

        $this->actingAs($accounts)->patch(route('tagore.inventory.stocktakes.post',$stocktake->id))
            ->assertStatus(422);
        $this->assertDatabaseHas('tagore_inventory_stocktakes',['id'=>$stocktake->id,'status'=>'draft','finance_journal_id'=>null]);
        $this->assertEquals(10.000,(float)DB::table('tagore_inventory_items')->where('id',$itemId)->value('quantity'));
        $this->assertSame(0,DB::table('tagore_inventory_movements')->where('reference_type','stocktake')->where('reference_id',$stocktake->id)->count());
    }

    public function test_supplier_settlement_posts_balanced_cash_bank_journal_and_rejects_overpayment(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)
            ->where('status','active')->whereNull('deleted_at')->firstOrFail();
        [$assetId,$adjustmentId,$payableId]=$this->configureInventoryFinanceMapping($owner,(int)$institution->id);
        $cashBankId=DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id'=>$institution->id,'code'=>'QA-CASH-'.bin2hex(random_bytes(3)),
            'name'=>'QA Operating Bank','account_type'=>'asset','normal_balance'=>'debit',
            'cash_flow_activity'=>'operating','opening_balance'=>0,'status'=>'active',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $vendorId=DB::table('tagore_inventory_vendors')->insertGetId([
            'institution_id'=>$institution->id,'name'=>'QA Settlement Vendor','status'=>'active',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $itemId=DB::table('tagore_inventory_items')->insertGetId([
            'institution_id'=>$institution->id,'name'=>'QA Settlement Stock','sku'=>'QA-SETTLE-'.bin2hex(random_bytes(3)),
            'category'=>'QA','unit'=>'pcs','quantity'=>0,'reorder_level'=>0,'unit_cost'=>10,
            'vendor_id'=>$vendorId,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $poId=DB::table('tagore_inventory_purchase_orders')->insertGetId([
            'institution_id'=>$institution->id,'vendor_id'=>$vendorId,'po_no'=>'QA-SETTLE-PO-'.bin2hex(random_bytes(3)),
            'order_date'=>today()->toDateString(),'total_amount'=>100,'status'=>'approved',
            'approved_by'=>$owner->id,'approved_at'=>now(),'created_by'=>$owner->id,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $lineId=DB::table('tagore_inventory_purchase_order_items')->insertGetId([
            'purchase_order_id'=>$poId,'inventory_item_id'=>$itemId,'ordered_quantity'=>10,'received_quantity'=>0,
            'unit_cost'=>10,'line_total'=>100,'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($owner)->patch(route('tagore.inventory.po.receive',$poId),[
            'client_reference'=>'QA-SETTLE-GRN-'.bin2hex(random_bytes(3)),
            'lines_json'=>json_encode([['purchase_order_item_id'=>$lineId,'received_quantity'=>10,'unit_cost'=>10]]),
        ])->assertRedirect()->assertSessionHas('success');

        $clientReference='QA-SUPPLIER-PAY-'.bin2hex(random_bytes(4));
        $payload=[
            'institution_id'=>$institution->id,'vendor_id'=>$vendorId,'source_module'=>'inventory',
            'amount'=>60,'payment_date'=>today()->toDateString(),'payment_mode'=>'bank_transfer',
            'reference'=>'QA-UTR-'.bin2hex(random_bytes(3)),'client_reference'=>$clientReference,
            'payment_account_id'=>$cashBankId,
        ];
        $this->actingAs($owner)->post(route('tagore.inventory.supplier-payment'),$payload)
            ->assertRedirect()->assertSessionHas('success');
        $payment=DB::table('tagore_supplier_payments')->where('client_reference',$clientReference)->firstOrFail();
        $this->assertDatabaseHas('tagore_finance_journals',[
            'id'=>$payment->finance_journal_id,'source_key'=>'supplier-payment:'.$payment->id,'status'=>'posted',
        ]);
        $lines=DB::table('tagore_finance_journal_lines')->where('journal_id',$payment->finance_journal_id)->get()->keyBy('account_id');
        $this->assertEquals(60.00,(float)$lines->get($payableId)->debit);
        $this->assertEquals(60.00,(float)$lines->get($cashBankId)->credit);
        $this->assertEquals(60.00,(float)$lines->sum('debit'));
        $this->assertEquals(60.00,(float)$lines->sum('credit'));

        // Exact retry is idempotent and cannot create a second payment or journal.
        $this->actingAs($owner)->post(route('tagore.inventory.supplier-payment'),$payload)
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1,DB::table('tagore_supplier_payments')->where('client_reference',$clientReference)->count());
        $this->assertSame(1,DB::table('tagore_finance_journals')->where('source_key','supplier-payment:'.$payment->id)->count());
        $this->actingAs($owner)->post(route('tagore.inventory.supplier-payment'),array_merge($payload,[
            'reference'=>'DIFFERENT-UTR',
        ]))->assertStatus(409);

        // Remaining payable is ₹40; an overpayment is rejected without ledger mutation.
        $this->actingAs($owner)->post(route('tagore.inventory.supplier-payment'),array_merge($payload,[
            'amount'=>41,'client_reference'=>'QA-SUPPLIER-OVERPAY-'.bin2hex(random_bytes(3)),
        ]))->assertStatus(422);
        $this->assertSame(1,DB::table('tagore_supplier_payments')->where('vendor_id',$vendorId)->count());
        $this->assertSame(1,DB::table('tagore_finance_journals')->where('institution_id',$institution->id)
            ->where('source_key','like','supplier-payment:%')->count());
    }

    public function test_purchase_order_creator_cannot_approve_their_own_order(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $vendorId = DB::table('tagore_inventory_vendors')->insertGetId([
            'institution_id' => $institution->id, 'name' => 'QA PO Approval Vendor', 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $poId = DB::table('tagore_inventory_purchase_orders')->insertGetId([
            'institution_id' => $institution->id, 'vendor_id' => $vendorId,
            'po_no' => 'QA-SELF-APPROVE-' . bin2hex(random_bytes(3)), 'order_date' => today()->toDateString(),
            'total_amount' => 100, 'status' => 'draft', 'created_by' => $owner->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($owner)->patch(route('tagore.inventory.po.approve', $poId))->assertForbidden();
        $this->assertDatabaseHas('tagore_inventory_purchase_orders', ['id' => $poId, 'status' => 'draft', 'approved_by' => null]);
    }
}
