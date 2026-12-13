<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\FeeService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreCashierRefundWorkflowTest extends TestCase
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

    private function fixture(): array
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)
            ->where('status','active')->whereNull('deleted_at')->firstOrFail();
        $cashierId=DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('r.code','CASHIER')->where('ur.status','active')
            ->where('ur.institution_id',$institution->id)
            ->value('ur.user_id');
        $this->assertNotNull($cashierId,'Seeded cashier must be assigned to the test institution.');
        $cashier=User::query()->findOrFail($cashierId);
        $student=DB::table('users')->where('school_id',$institution->school_id)
            ->where('usergroup_id',6)->where('status','active')->whereNull('deleted_at')->firstOrFail();
        return [$owner,$cashier,$student,$institution];
    }

    private function offlinePayment(User $cashier, object $student, object $institution): array
    {
        $service=app(FeeService::class);
        $obligationId=$service->createObligation((int)$student->id,(int)$institution->id,[
            'due_date'=>today()->toDateString(),
            'items'=>[['fee_head'=>'QA Refund Fee','gross_amount'=>100]],
        ],(int)$cashier->id);
        $paymentId=$service->recordOfflinePayment(
            (int)$student->id,(int)$institution->id,100.00,null,(int)$cashier->id,
            'QA-CASH-REFUND-'.bin2hex(random_bytes(3)),
            [['fee_obligation_id'=>$obligationId,'amount'=>100.00]],
            'cash',null
        );
        return [$obligationId,$paymentId];
    }

    public function test_cashier_refund_request_requires_independent_approval_and_reverses_fee_ledger(): void
    {
        [$owner,$cashier,$student,$institution]=$this->fixture();
        [$obligationId,$paymentId]=$this->offlinePayment($cashier,$student,$institution);

        $this->actingAs($cashier)->post(route('tagore.cashier.refunds.request',$paymentId),[
            'amount'=>25,'reason'=>'Parent overpaid at counter; partial cash return approved by principal.',
        ])->assertRedirect()->assertSessionHas('success');
        $refund=DB::table('tagore_payment_refund_requests')->where('payment_id',$paymentId)->firstOrFail();
        $this->assertSame('pending',$refund->status);

        $this->actingAs($owner)->post(route('tagore.cashier.refunds.decision',$refund->id),[
            'decision'=>'approved','refund_reference'=>'CASH-RETURN-001',
            'refund_date'=>today()->toDateString(),'decision_notes'=>'Cash returned against signed voucher.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('tagore_payments',['id'=>$paymentId,'status'=>'partially_refunded']);
        $this->assertDatabaseHas('tagore_fee_obligations',[
            'id'=>$obligationId,'paid_amount'=>75.00,'outstanding_amount'=>25.00,'status'=>'partial',
        ]);
        $this->assertDatabaseHas('tagore_payment_refund_allocations',[
            'refund_request_id'=>$refund->id,'fee_obligation_id'=>$obligationId,'amount'=>25.00,
        ]);
        $this->assertDatabaseHas('tagore_financial_transactions',[
            'reference_type'=>'tagore_payment_refund_request','reference_id'=>$refund->id,
            'transaction_type'=>'REFUND','debit'=>25.00,'credit'=>0,
        ]);

        $this->actingAs($cashier)->post(route('tagore.cashier.refunds.request',$paymentId),[
            'amount'=>75,'reason'=>'Close the remaining receipt balance.',
        ])->assertRedirect()->assertSessionHas('success');
        $second=DB::table('tagore_payment_refund_requests')->where('payment_id',$paymentId)
            ->where('status','pending')->firstOrFail();
        $this->actingAs($owner)->post(route('tagore.cashier.refunds.decision',$second->id),[
            'decision'=>'approved','refund_reference'=>'CASH-RETURN-002',
            'refund_date'=>today()->toDateString(),'decision_notes'=>'Remaining balance returned.',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('tagore_payments',['id'=>$paymentId,'status'=>'refunded']);
        $this->assertDatabaseHas('tagore_fee_obligations',[
            'id'=>$obligationId,'paid_amount'=>0.00,'outstanding_amount'=>100.00,'status'=>'pending',
        ]);
        $this->assertSame(100.00,(float)DB::table('tagore_payment_refund_allocations')
            ->where('payment_allocation_id',DB::table('tagore_payment_allocations')->where('payment_id',$paymentId)->value('id'))
            ->sum('amount'));
    }

    public function test_cashier_cannot_approve_own_refund_and_duplicate_or_excess_requests_are_blocked(): void
    {
        [$owner,$cashier,$student,$institution]=$this->fixture();
        [$obligationId,$paymentId]=$this->offlinePayment($cashier,$student,$institution);
        $this->actingAs($cashier)->post(route('tagore.cashier.refunds.request',$paymentId),[
            'amount'=>60,'reason'=>'Partial refund pending approval.',
        ])->assertRedirect();

        $refund=DB::table('tagore_payment_refund_requests')->where('payment_id',$paymentId)->firstOrFail();
        $this->actingAs($cashier)->post(route('tagore.cashier.refunds.decision',$refund->id),[
            'decision'=>'approved','refund_reference'=>'SELF-APPROVAL',
            'refund_date'=>today()->toDateString(),
        ])->assertForbidden();

        $this->actingAs($cashier)->post(route('tagore.cashier.refunds.request',$paymentId),[
            'amount'=>50,'reason'=>'This would exceed the available unreserved amount.',
        ])->assertStatus(422);
        $this->assertDatabaseHas('tagore_payment_refund_requests',['id'=>$refund->id,'status'=>'pending']);
        $this->assertDatabaseHas('tagore_payments',['id'=>$paymentId,'status'=>'success']);
    }
}
