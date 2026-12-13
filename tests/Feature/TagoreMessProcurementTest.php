<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreMessProcurementTest extends TestCase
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

    private function configureMessFinanceMapping(User $owner, int $institutionId): array
    {
        $assetId=DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id'=>$institutionId,'code'=>'QA-MESS-ASSET-'.bin2hex(random_bytes(3)),
            'name'=>'QA Mess Inventory Asset','account_type'=>'asset','normal_balance'=>'debit',
            'opening_balance'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $adjustmentId=DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id'=>$institutionId,'code'=>'QA-MESS-ADJ-'.bin2hex(random_bytes(3)),
            'name'=>'QA Mess Stock Adjustment','account_type'=>'expense','normal_balance'=>'debit',
            'opening_balance'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $payableId=DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id'=>$institutionId,'code'=>'QA-MESS-PAY-'.bin2hex(random_bytes(3)),
            'name'=>'QA Mess Supplier Payable','account_type'=>'liability','normal_balance'=>'credit',
            'opening_balance'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($owner)->post(route('tagore.inventory.finance-mapping'),[
            'institution_id'=>$institutionId,'inventory_asset_account_id'=>$assetId,
            'inventory_adjustment_account_id'=>$adjustmentId,'inventory_payable_account_id'=>$payableId,
        ])->assertRedirect()->assertSessionHas('success');
        return [$assetId,$payableId];
    }

    public function test_mess_procurement_requires_independent_approval_and_supports_partial_idempotent_receipts(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $accounts=User::query()->where('email','accounts@tagore-demo.local')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)
            ->where('status','active')->whereNull('deleted_at')->firstOrFail();
        [$assetAccountId,$payableAccountId]=$this->configureMessFinanceMapping($owner,(int)$institution->id);
        $vendorId=DB::table('tagore_inventory_vendors')->insertGetId([
            'institution_id'=>$institution->id,'name'=>'QA Mess Vendor '.bin2hex(random_bytes(3)),
            'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $stockItemId=DB::table('tagore_hostel_mess_stock_items')->insertGetId([
            'institution_id'=>$institution->id,'name'=>'QA Mess Rice '.bin2hex(random_bytes(3)),
            'unit'=>'kg','quantity'=>10,'reorder_level'=>3,'unit_cost'=>10,
            'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);

        $this->actingAs($owner)->post(route('tagore.parity-workflows.mess.purchase-orders.store'),[
            'institution_id'=>$institution->id,'vendor_id'=>$vendorId,'notes'=>'Monthly mess supplies',
            'items_json'=>json_encode([['stock_item_id'=>$stockItemId,'quantity'=>5,'unit_cost'=>12]]),
        ])->assertRedirect()->assertSessionHas('success');
        $po=DB::table('tagore_hostel_mess_purchase_orders')->where('institution_id',$institution->id)
            ->where('vendor_id',$vendorId)->orderByDesc('id')->firstOrFail();
        $poLine=DB::table('tagore_hostel_mess_purchase_order_lines')->where('purchase_order_id',$po->id)->firstOrFail();
        $this->assertSame('draft',$po->status);
        $this->assertEquals(60.00,(float)$po->total_amount);

        $this->actingAs($owner)->patch(route('tagore.parity-workflows.mess.purchase-orders.approve',$po->id))->assertForbidden();
        $this->actingAs($accounts)->patch(route('tagore.parity-workflows.mess.purchase-orders.approve',$po->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_hostel_mess_purchase_orders',[
            'id'=>$po->id,'status'=>'approved','approved_by'=>$accounts->id,
        ]);

        $firstReceipt=[
            'client_reference'=>'QA-MESS-CHALLAN-'.bin2hex(random_bytes(3)),
            'notes'=>'First partial receipt',
            'lines_json'=>json_encode([[
                'purchase_order_item_id'=>$poLine->id,'received_quantity'=>3,'unit_cost'=>12,
            ]]),
        ];
        $this->actingAs($accounts)->patch(route('tagore.parity-workflows.mess.purchase-orders.receive',$po->id),$firstReceipt)
            ->assertRedirect()->assertSessionHas('success');
        $firstGrn=DB::table('tagore_hostel_mess_goods_receipts')
            ->where('client_reference',$firstReceipt['client_reference'])->firstOrFail();
        $stock=DB::table('tagore_hostel_mess_stock_items')->where('id',$stockItemId)->firstOrFail();
        $this->assertEquals(13.000,(float)$stock->quantity);
        $this->assertEquals(10.46,(float)$stock->unit_cost);
        $this->assertNotNull($firstGrn->finance_journal_id);
        $this->assertDatabaseHas('tagore_finance_journals',['id'=>$firstGrn->finance_journal_id,'source_key'=>'hostel-mess-grn:'.$firstGrn->id,'status'=>'posted']);
        $journalLines=DB::table('tagore_finance_journal_lines')->where('journal_id',$firstGrn->finance_journal_id)->get()->keyBy('account_id');
        $this->assertEquals(36.00,(float)$journalLines->get($assetAccountId)->debit);
        $this->assertEquals(36.00,(float)$journalLines->get($payableAccountId)->credit);
        $this->assertDatabaseHas('tagore_hostel_mess_purchase_orders',['id'=>$po->id,'status'=>'partial']);
        $this->assertDatabaseHas('tagore_hostel_mess_purchase_order_lines',['id'=>$poLine->id,'received_quantity'=>'3.000']);

        // A repeated supplier challan reference must not create another receipt or stock movement.
        $this->actingAs($accounts)->patch(route('tagore.parity-workflows.mess.purchase-orders.receive',$po->id),$firstReceipt)
            ->assertRedirect()->assertSessionHas('success');
        $this->assertSame(1,DB::table('tagore_hostel_mess_goods_receipts')->where('client_reference',$firstReceipt['client_reference'])->count());
        $this->assertEquals(13.000,(float)DB::table('tagore_hostel_mess_stock_items')->where('id',$stockItemId)->value('quantity'));

        $this->actingAs($accounts)->patch(route('tagore.parity-workflows.mess.purchase-orders.receive',$po->id),[
            'client_reference'=>'QA-MESS-FINAL-'.bin2hex(random_bytes(3)),
            'lines_json'=>json_encode([[
                'purchase_order_item_id'=>$poLine->id,'received_quantity'=>2,'unit_cost'=>14,
            ]]),
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_hostel_mess_purchase_orders',['id'=>$po->id,'status'=>'received']);
        $this->assertEquals(15.000,(float)DB::table('tagore_hostel_mess_stock_items')->where('id',$stockItemId)->value('quantity'));
        $this->assertSame(2,DB::table('tagore_hostel_mess_goods_receipts')->where('purchase_order_id',$po->id)->count());
        $this->assertSame(2,DB::table('tagore_hostel_mess_stock_movements')->where('stock_item_id',$stockItemId)->where('movement_type','received')->count());
        $this->assertSame(2,DB::table('tagore_hostel_mess_goods_receipt_lines')->where('stock_item_id',$stockItemId)->count());
        $this->assertSame(2,DB::table('tagore_finance_journals')->where('institution_id',$institution->id)->where('source_key','like','hostel-mess-grn:%')->count());
    }


    public function test_mess_stock_receipts_consumption_and_wastage_post_balanced_finance_entries(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)
            ->where('status','active')->whereNull('deleted_at')->firstOrFail();
        [$assetAccountId,$payableAccountId]=$this->configureMessFinanceMapping($owner,(int)$institution->id);
        $adjustmentAccountId=(int)DB::table('tagore_inventory_finance_mappings')
            ->where('institution_id',$institution->id)->value('inventory_adjustment_account_id');
        $stockItemId=DB::table('tagore_hostel_mess_stock_items')->insertGetId([
            'institution_id'=>$institution->id,'name'=>'QA Mess Ledger Item '.bin2hex(random_bytes(3)),
            'unit'=>'kg','quantity'=>10,'reorder_level'=>2,'unit_cost'=>5,
            'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);

        $this->actingAs($owner)->post(route('tagore.parity-workflows.mess.movements.store'),[
            'institution_id'=>$institution->id,'stock_item_id'=>$stockItemId,
            'movement_type'=>'consumed','quantity'=>2,'notes'=>'Kitchen meal preparation',
        ])->assertRedirect()->assertSessionHas('success');
        $this->actingAs($owner)->post(route('tagore.parity-workflows.mess.movements.store'),[
            'institution_id'=>$institution->id,'stock_item_id'=>$stockItemId,
            'movement_type'=>'received','quantity'=>3,'unit_cost'=>6,'reference'=>'QA-MESS-STOCK-IN',
        ])->assertRedirect()->assertSessionHas('success');

        $movements=DB::table('tagore_hostel_mess_stock_movements')->where('stock_item_id',$stockItemId)->orderBy('id')->get();
        $this->assertCount(2,$movements);
        $this->assertNotNull($movements[0]->finance_journal_id);
        $this->assertNotNull($movements[1]->finance_journal_id);
        $consumptionLines=DB::table('tagore_finance_journal_lines')->where('journal_id',$movements[0]->finance_journal_id)->get()->keyBy('account_id');
        $receiptLines=DB::table('tagore_finance_journal_lines')->where('journal_id',$movements[1]->finance_journal_id)->get()->keyBy('account_id');
        $this->assertEquals(10.00,(float)$consumptionLines->get($adjustmentAccountId)->debit);
        $this->assertEquals(10.00,(float)$consumptionLines->get($assetAccountId)->credit);
        $this->assertEquals(18.00,(float)$receiptLines->get($assetAccountId)->debit);
        $this->assertEquals(18.00,(float)$receiptLines->get($payableAccountId)->credit);
        $this->assertSame(2,DB::table('tagore_finance_journals')->where('source_key','like','hostel-mess-movement:%')->count());
    }

    public function test_mess_supplier_settlement_uses_received_mess_invoice_balance_and_posts_payable_reduction(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $accounts=User::query()->where('email','accounts@tagore-demo.local')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)
            ->where('status','active')->whereNull('deleted_at')->firstOrFail();
        [, $payableId]=$this->configureMessFinanceMapping($owner,(int)$institution->id);
        $cashBankId=DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id'=>$institution->id,'code'=>'QA-MESS-BANK-'.bin2hex(random_bytes(3)),
            'name'=>'QA Mess Operating Bank','account_type'=>'asset','normal_balance'=>'debit',
            'cash_flow_activity'=>'operating','opening_balance'=>0,'status'=>'active',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $vendorId=DB::table('tagore_inventory_vendors')->insertGetId([
            'institution_id'=>$institution->id,'name'=>'QA Mess Settlement Vendor '.bin2hex(random_bytes(3)),
            'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $stockItemId=DB::table('tagore_hostel_mess_stock_items')->insertGetId([
            'institution_id'=>$institution->id,'name'=>'QA Mess Settlement Rice '.bin2hex(random_bytes(3)),
            'unit'=>'kg','quantity'=>0,'reorder_level'=>0,'unit_cost'=>0,'status'=>'active',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($owner)->post(route('tagore.parity-workflows.mess.purchase-orders.store'),[
            'institution_id'=>$institution->id,'vendor_id'=>$vendorId,
            'items_json'=>json_encode([['stock_item_id'=>$stockItemId,'quantity'=>5,'unit_cost'=>20]]),
        ])->assertRedirect()->assertSessionHas('success');
        $po=DB::table('tagore_hostel_mess_purchase_orders')->where('vendor_id',$vendorId)->orderByDesc('id')->firstOrFail();
        $line=DB::table('tagore_hostel_mess_purchase_order_lines')->where('purchase_order_id',$po->id)->firstOrFail();
        $this->actingAs($accounts)->patch(route('tagore.parity-workflows.mess.purchase-orders.approve',$po->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->actingAs($accounts)->patch(route('tagore.parity-workflows.mess.purchase-orders.receive',$po->id),[
            'client_reference'=>'QA-MESS-SETTLE-GRN-'.bin2hex(random_bytes(3)),
            'lines_json'=>json_encode([['purchase_order_item_id'=>$line->id,'received_quantity'=>5,'unit_cost'=>20]]),
        ])->assertRedirect()->assertSessionHas('success');

        $reference='QA-MESS-SETTLE-PAY-'.bin2hex(random_bytes(4));
        $this->actingAs($accounts)->post(route('tagore.inventory.supplier-payment'),[
            'institution_id'=>$institution->id,'vendor_id'=>$vendorId,'source_module'=>'hostel_mess',
            'amount'=>70,'payment_date'=>today()->toDateString(),'payment_mode'=>'bank_transfer',
            'reference'=>'QA-MESS-UTR-'.bin2hex(random_bytes(3)),'client_reference'=>$reference,
            'payment_account_id'=>$cashBankId,
        ])->assertRedirect()->assertSessionHas('success');
        $payment=DB::table('tagore_supplier_payments')->where('client_reference',$reference)->firstOrFail();
        $this->assertDatabaseHas('tagore_finance_journals',[
            'id'=>$payment->finance_journal_id,'source_key'=>'supplier-payment:'.$payment->id,'status'=>'posted',
        ]);
        $lines=DB::table('tagore_finance_journal_lines')->where('journal_id',$payment->finance_journal_id)->get()->keyBy('account_id');
        $this->assertEquals(70.00,(float)$lines->get($payableId)->debit);
        $this->assertEquals(70.00,(float)$lines->get($cashBankId)->credit);
        $this->actingAs($accounts)->post(route('tagore.inventory.supplier-payment'),[
            'institution_id'=>$institution->id,'vendor_id'=>$vendorId,'source_module'=>'hostel_mess',
            'amount'=>31,'payment_date'=>today()->toDateString(),'payment_mode'=>'bank_transfer',
            'reference'=>'QA-MESS-OVERPAY-UTR','client_reference'=>'QA-MESS-OVERPAY-'.bin2hex(random_bytes(3)),
            'payment_account_id'=>$cashBankId,
        ])->assertStatus(422);
        $this->assertSame(1,DB::table('tagore_supplier_payments')->where('vendor_id',$vendorId)->count());
    }

    public function test_mess_receipt_cannot_exceed_outstanding_order_quantity(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $accounts=User::query()->where('email','accounts@tagore-demo.local')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)
            ->where('status','active')->whereNull('deleted_at')->firstOrFail();
        $vendorId=DB::table('tagore_inventory_vendors')->insertGetId([
            'institution_id'=>$institution->id,'name'=>'QA Mess Limit Vendor '.bin2hex(random_bytes(3)),
            'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $stockItemId=DB::table('tagore_hostel_mess_stock_items')->insertGetId([
            'institution_id'=>$institution->id,'name'=>'QA Mess Limit Item '.bin2hex(random_bytes(3)),
            'unit'=>'kg','quantity'=>0,'reorder_level'=>0,'unit_cost'=>0,
            'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($owner)->post(route('tagore.parity-workflows.mess.purchase-orders.store'),[
            'institution_id'=>$institution->id,'vendor_id'=>$vendorId,
            'items_json'=>json_encode([['stock_item_id'=>$stockItemId,'quantity'=>2,'unit_cost'=>5]]),
        ])->assertRedirect();
        $po=DB::table('tagore_hostel_mess_purchase_orders')->where('vendor_id',$vendorId)->orderByDesc('id')->firstOrFail();
        $line=DB::table('tagore_hostel_mess_purchase_order_lines')->where('purchase_order_id',$po->id)->firstOrFail();
        $this->actingAs($accounts)->patch(route('tagore.parity-workflows.mess.purchase-orders.approve',$po->id))->assertRedirect();
        $this->actingAs($accounts)->patch(route('tagore.parity-workflows.mess.purchase-orders.receive',$po->id),[
            'client_reference'=>'QA-MESS-OVER-'.bin2hex(random_bytes(3)),
            'lines_json'=>json_encode([['purchase_order_item_id'=>$line->id,'received_quantity'=>3,'unit_cost'=>5]]),
        ])->assertStatus(422);
        $this->assertEquals(0.000,(float)DB::table('tagore_hostel_mess_stock_items')->where('id',$stockItemId)->value('quantity'));
        $this->assertSame(0,DB::table('tagore_hostel_mess_goods_receipts')->where('purchase_order_id',$po->id)->count());
    }
}
