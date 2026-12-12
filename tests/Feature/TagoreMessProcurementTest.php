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

    public function test_mess_procurement_requires_independent_approval_and_supports_partial_idempotent_receipts(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->firstOrFail();
        $accounts=User::query()->where('email','accounts@tagore-demo.local')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)
            ->where('status','active')->whereNull('deleted_at')->firstOrFail();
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
