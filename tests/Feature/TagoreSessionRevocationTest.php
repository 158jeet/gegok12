<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreSessionRevocationTest extends TestCase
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

    public function test_owner_password_reset_invalidates_the_target_web_session_and_api_tokens(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $target = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $version = (int) $target->auth_version;
        $token = $target->createToken('session-revocation-test')->accessToken;

        $this->withSession(['tagore_auth_version' => $version])->actingAs($target)->get(route('tagore.dashboard'))->assertOk();
        $this->actingAs($owner)->post('/tagore/admin/users/'.$target->id.'/password')->assertRedirect();

        $this->assertSame($version + 1, (int) DB::table('users')->where('id', $target->id)->value('auth_version'));
        $target->refresh();
        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
        $this->withSession(['tagore_auth_version' => $version])->actingAs($target)->get(route('tagore.dashboard'))->assertRedirect(route('login'));
    }

    public function test_disabled_account_is_rejected_even_with_an_existing_web_session(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $target = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $version = (int) $target->auth_version;

        $this->withSession(['tagore_auth_version' => $version])->actingAs($target)->get(route('tagore.dashboard'))->assertOk();
        $this->actingAs($owner)->patch('/tagore/admin/users/'.$target->id.'/status', ['status' => 'disabled'])->assertRedirect();
        $this->assertSame($version + 1, (int) DB::table('users')->where('id', $target->id)->value('auth_version'));
        $target->refresh();
        $this->withSession(['tagore_auth_version' => $version])->actingAs($target)->get(route('tagore.dashboard'))->assertRedirect(route('login'));
    }
}