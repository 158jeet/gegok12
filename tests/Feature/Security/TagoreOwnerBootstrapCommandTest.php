<?php

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreOwnerBootstrapCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // The bootstrap scenarios deliberately deactivate all Owner assignments.
        // Keep those destructive fixtures isolated so later suites retain the
        // canonical seeded group-wide Owner.
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        foreach (['TAGORE_OWNER_EMAIL', 'TAGORE_OWNER_NAME', 'TAGORE_OWNER_PASSWORD'] as $key) {
            putenv($key);
            unset($_ENV[$key], $_SERVER[$key]);
        }
        if (DB::transactionLevel() > 0) {
            DB::rollBack();
        }
        parent::tearDown();
    }

    public function test_bootstrap_creates_one_group_wide_owner_and_is_idempotent(): void
    {
        $ownerRoleId = DB::table('tagore_roles')->where('code', 'OWNER')->value('id');
        $this->assertNotNull($ownerRoleId);
        DB::table('tagore_user_roles')->where('role_id', $ownerRoleId)->update([
            'status' => 'inactive',
            'updated_at' => now(),
        ]);

        $this->setBootstrapEnvironment(
            'bootstrap-owner@tagore-demo.local',
            'Bootstrap Owner QA',
            'A_Strong_Bootstrap_Password_2026!'
        );

        $this->artisan('tagore:owner:bootstrap')->assertExitCode(0);

        $owner = DB::table('users')->where('email', 'bootstrap-owner@tagore-demo.local')->first();
        $this->assertNotNull($owner);
        $this->assertSame(3, (int) $owner->usergroup_id);
        $this->assertDatabaseHas('tagore_user_roles', [
            'user_id' => $owner->id,
            'role_id' => $ownerRoleId,
            'institution_id' => null,
            'status' => 'active',
        ]);

        $this->setBootstrapEnvironment(
            'second-owner@tagore-demo.local',
            'Second Owner Must Not Exist',
            'Another_Strong_Password_2026!'
        );
        $this->artisan('tagore:owner:bootstrap')->assertExitCode(0);

        $this->assertDatabaseMissing('users', ['email' => 'second-owner@tagore-demo.local']);
        $this->assertSame(1, DB::table('tagore_user_roles')
            ->where('role_id', $ownerRoleId)
            ->where('status', 'active')
            ->count());
    }

    public function test_bootstrap_rejects_a_weak_password_without_creating_an_account(): void
    {
        $ownerRoleId = DB::table('tagore_roles')->where('code', 'OWNER')->value('id');
        DB::table('tagore_user_roles')->where('role_id', $ownerRoleId)->update([
            'status' => 'inactive',
            'updated_at' => now(),
        ]);

        $this->setBootstrapEnvironment(
            'weak-owner@tagore-demo.local',
            'Weak Password Owner',
            'weak'
        );

        $this->artisan('tagore:owner:bootstrap')->assertExitCode(1);
        $this->assertDatabaseMissing('users', ['email' => 'weak-owner@tagore-demo.local']);
    }

    private function setBootstrapEnvironment(string $email, string $name, string $password): void
    {
        foreach ([
            'TAGORE_OWNER_EMAIL' => $email,
            'TAGORE_OWNER_NAME' => $name,
            'TAGORE_OWNER_PASSWORD' => $password,
        ] as $key => $value) {
            putenv($key.'='.$value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }
}
