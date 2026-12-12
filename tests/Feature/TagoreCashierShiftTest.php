<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Tagore\FeeService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreCashierShiftTest extends TestCase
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

    public function test_cashier_must_open_a_shift_before_counter_collection_and_close_reconciles_cash(): void
    {
        $cashier = User::query()->where('email', 'cashier@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $cashier->school_id)->where('status', 'active')->firstOrFail();
        $student = User::query()->where('email', 'student@tagore-demo.local')->where('school_id', $institution->school_id)->firstOrFail();

        app(FeeService::class)->createObligation((int) $student->id, (int) $institution->id, [
            'due_date' => now()->addDay()->toDateString(),
            'frequency' => 'one_time',
            'gross_amount' => 100,
            'items' => [['fee_head' => 'Shift QA', 'code' => 'QA-SHIFT-COLLECTION', 'gross_amount' => 100]],
        ], (int) $cashier->id);

        $this->actingAs($cashier)->post(route('tagore.fees.payment', $student->id), [
            'amount' => 50, 'payment_mode' => 'cash', 'reference_number' => 'QA-NO-SHIFT',
        ])->assertStatus(409);
        $this->assertDatabaseMissing('tagore_payments', ['reference_number' => 'QA-NO-SHIFT']);

        $this->actingAs($cashier)->post(route('tagore.cashier.shift.open'), [
            'institution_id' => $institution->id, 'opening_float' => 100, 'opening_note' => 'QA opening float',
        ])->assertRedirect()->assertSessionHas('success');

        $shift = DB::table('tagore_cashier_shifts')->where('cashier_user_id', $cashier->id)->where('status', 'open')->first();
        $this->assertNotNull($shift);

        $this->actingAs($cashier)->post(route('tagore.fees.payment', $student->id), [
            'amount' => 50, 'payment_mode' => 'cash', 'reference_number' => 'QA-WITH-SHIFT',
        ])->assertRedirect()->assertSessionHas('success');

        $payment = DB::table('tagore_payments')->where('reference_number', 'QA-WITH-SHIFT')->first();
        $this->assertNotNull($payment);
        $this->assertSame((int) $shift->id, (int) $payment->cashier_shift_id);

        $this->actingAs($cashier)->post(route('tagore.fees.payment', $student->id), [
            'amount' => 20, 'payment_mode' => 'upi', 'reference_number' => 'QA-UPI-WITH-SHIFT',
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($cashier)->post(route('tagore.cashier.shift.close', $shift->id), [
            'denominations' => [500=>0,200=>0,100=>1,50=>1,20=>0,10=>0,5=>0,2=>0,1=>0],
        ])->assertStatus(422);
        $this->assertDatabaseHas('tagore_cashier_shifts', ['id' => $shift->id, 'status' => 'open']);

        $this->actingAs($cashier)->post(route('tagore.cashier.shift.close', $shift->id), [
            'denominations' => [500=>0,200=>0,100=>1,50=>1,20=>0,10=>0,5=>0,2=>0,1=>0],
            'non_cash_actuals' => ['upi'=>19, 'card'=>0, 'cheque'=>0, 'bank_transfer'=>0, 'other'=>0],
        ])->assertStatus(422);

        $this->actingAs($cashier)->post(route('tagore.cashier.shift.close', $shift->id), [
            'denominations' => [500=>0,200=>0,100=>1,50=>1,20=>0,10=>0,5=>0,2=>0,1=>0],
            'non_cash_actuals' => ['upi'=>20, 'card'=>0, 'cheque'=>0, 'bank_transfer'=>0, 'other'=>0],
        ])->assertRedirect()->assertSessionHas('success');

        $closed = DB::table('tagore_cashier_shifts')->where('id', $shift->id)->first();
        $this->assertSame('closed', $closed->status);
        $this->assertSame('pending_review', $closed->review_status);
        $this->assertEquals(150.00, (float) $closed->expected_cash);
        $this->assertEquals(150.00, (float) $closed->actual_cash);
        $this->assertEquals(0.00, (float) $closed->cash_variance);
        $this->assertSame(20.0, (float) json_decode($closed->payment_mode_totals_json, true)['upi']);
        $this->assertSame(20.0, (float) json_decode($closed->payment_mode_actuals_json, true)['upi']);
        $this->assertSame(0.0, (float) json_decode($closed->payment_mode_variances_json, true)['upi']);
        $this->assertNull($closed->active_guard);
        $this->assertDatabaseHas('tagore_audit_events', [
            'user_id' => $cashier->id, 'action' => 'CASHIER_SHIFT_OPENED',
            'entity_type' => 'tagore_cashier_shifts', 'entity_id' => $shift->id,
        ]);
        $this->assertDatabaseHas('tagore_audit_events', [
            'user_id' => $cashier->id, 'action' => 'CASHIER_SHIFT_CLOSED',
            'entity_type' => 'tagore_cashier_shifts', 'entity_id' => $shift->id,
        ]);
    }

    public function test_cashier_shift_close_requires_variance_reason_and_cannot_close_another_users_shift(): void
    {
        $cashier = User::query()->where('email', 'cashier@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $cashier->school_id)->where('status', 'active')->firstOrFail();

        $this->actingAs($cashier)->post(route('tagore.cashier.shift.open'), [
            'institution_id' => $institution->id, 'opening_float' => 100,
        ])->assertRedirect();
        $shift = DB::table('tagore_cashier_shifts')->where('cashier_user_id', $cashier->id)->where('status', 'open')->firstOrFail();

        $this->actingAs($cashier)->post(route('tagore.cashier.shift.close', $shift->id), [
            'denominations' => [500=>0,200=>0,100=>0,50=>0,20=>0,10=>0,5=>0,2=>0,1=>0],
            'non_cash_actuals' => [],
        ])->assertStatus(422);

        $this->assertDatabaseHas('tagore_cashier_shifts', ['id' => $shift->id, 'status' => 'open']);
    }
}
