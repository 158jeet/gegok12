<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TagoreParentHostelFeeAcceptanceTest extends TestCase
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

    public function test_parent_can_see_and_partially_checkout_a_generated_monthly_hostel_fee(): void
    {
        $parent = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $link = DB::table('tagore_parent_students as ps')
            ->join('users as child', 'child.id', '=', 'ps.student_id')
            ->where('ps.parent_user_id', $parent->id)
            ->where('ps.status', 'active')
            ->where('child.status', 'active')
            ->whereNull('child.deleted_at')
            ->first(['ps.student_id']);

        $this->assertNotNull($link, 'The acceptance parent must have an active linked child.');
        $student = User::query()->whereKey($link->student_id)->whereNull('deleted_at')->firstOrFail();
        $institutionId = (int) DB::table('tagore_institutions')
            ->where('school_id', $student->school_id)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->value('id');
        $suffix = strtoupper(bin2hex(random_bytes(4)));

        $roomId = DB::table('tagore_hostel_rooms')->insertGetId([
            'institution_id' => $institutionId,
            'hostel_name' => 'Parent Fee QA Hostel',
            'room_no' => 'PF-' . $suffix,
            'beds' => 2,
            'fee' => 12500,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $allocationId = DB::table('tagore_hostel_allocations')->insertGetId([
            'room_id' => $roomId,
            'student_id' => $student->id,
            'bed_no' => 'A',
            'check_in' => today()->startOfMonth()->toDateString(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->artisan('tagore:hostel-fees:generate')->assertExitCode(0);
        $this->artisan('tagore:hostel-fees:generate')->assertExitCode(0);

        $cycle = DB::table('tagore_hostel_fee_cycles')->where('allocation_id', $allocationId)->first();
        $this->assertNotNull($cycle);
        $this->assertSame(1, DB::table('tagore_hostel_fee_cycles')->where('allocation_id', $allocationId)->count());
        $this->assertSame('12500.00', number_format((float) $cycle->amount, 2, '.', ''));

        config([
            'tagore.payment_gateway' => 'razorpay',
            'services.razorpay.key' => 'rzp_test_hostel_parent',
            'services.razorpay.secret' => 'hostel_parent_checkout_test_secret',
        ]);
        Http::fake([
            'https://api.razorpay.com/v1/orders' => Http::response([
                'id' => 'order_hostel_parent_' . strtolower($suffix),
            ], 201),
        ]);

        $response = $this->actingAs($parent)->get(route('tagore.parent.dashboard'));
        $response->assertOk()
            ->assertSee('Pay selected fee balances')
            ->assertSee('Hostel & boarding updates')
            ->assertSee('12,500.00');

        $checkout = $this->actingAs($parent)->post(route('tagore.payments.family.initiate'), [
            'allocations' => [[
                'fee_obligation_id' => $cycle->fee_obligation_id,
                'amount' => 5000,
            ]],
        ]);

        $checkout->assertOk()->assertViewIs('tagore.payments.family-checkout');
        $this->assertDatabaseHas('tagore_payment_order_allocations', [
            'fee_obligation_id' => $cycle->fee_obligation_id,
            'amount' => '5000.00',
        ]);
    }
}
