<?php

namespace Tests\Feature;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class RegistrationOtpVerificationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }

        parent::tearDown();
    }

    public function test_missing_registration_otp_is_rejected_without_an_undefined_offset(): void
    {
        $user = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();

        $this->actingAs($user)
            ->from('/verifyotp')
            ->post('/verifyotp', ['otp' => '123456'])
            ->assertRedirect('/verifyotp')
            ->assertSessionHasErrors('otp');
    }

    public function test_registration_otp_is_checked_and_consumed_atomically(): void
    {
        $user = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $now = Carbon::now();

        $authenticationId = DB::table('authentications')->insertGetId([
            'user_id' => $user->id,
            'type' => 'register',
            'token' => '654321',
            'ip_address' => '127.0.0.1',
            'expires_on' => $now->copy()->addMinutes(5),
            'status' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->actingAs($user)
            ->post('/verifyotp', ['otp' => '654321'])
            ->assertRedirect('/admin/dashboard');

        $this->assertDatabaseHas('authentications', [
            'id' => $authenticationId,
            'status' => 1,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'mobile_verified' => 1,
        ]);

        $this->from('/verifyotp')
            ->post('/verifyotp', ['otp' => '654321'])
            ->assertRedirect('/verifyotp')
            ->assertSessionHasErrors('otp');
    }

    public function test_valid_registration_otp_is_not_bound_to_the_request_ip(): void
    {
        $user = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $now = Carbon::now();

        $authenticationId = DB::table('authentications')->insertGetId([
            'user_id' => $user->id,
            'type' => 'register',
            'token' => '778899',
            'ip_address' => '127.0.0.1',
            'expires_on' => $now->copy()->addMinutes(5),
            'status' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.20'])
            ->actingAs($user)
            ->post('/verifyotp', ['otp' => '778899'])
            ->assertRedirect('/admin/dashboard');

        $this->assertDatabaseHas('authentications', [
            'id' => $authenticationId,
            'status' => 1,
        ]);
    }

    public function test_expired_registration_otp_cannot_be_consumed(): void
    {
        $user = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $now = Carbon::now();

        $authenticationId = DB::table('authentications')->insertGetId([
            'user_id' => $user->id,
            'type' => 'register',
            'token' => '111222',
            'ip_address' => '127.0.0.1',
            'expires_on' => $now->copy()->subMinute(),
            'status' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->actingAs($user)
            ->from('/verifyotp')
            ->post('/verifyotp', ['otp' => '111222'])
            ->assertRedirect('/verifyotp')
            ->assertSessionHasErrors('otp');

        $this->assertDatabaseHas('authentications', [
            'id' => $authenticationId,
            'status' => 0,
        ]);
    }
}
