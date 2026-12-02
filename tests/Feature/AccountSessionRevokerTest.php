<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\Security\AccountSessionRevoker;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class AccountSessionRevokerTest extends TestCase
{
    public function test_file_session_revoker_only_removes_the_target_users_sessions(): void
    {
        $target = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $other = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $directory = storage_path('framework/testing-sessions-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($directory);
        config(['session.driver' => 'file', 'session.encrypt' => false, 'session.files' => $directory]);
        $guardKey = Auth::guard('web')->getName();
        File::put($directory.'/target-session', serialize([$guardKey => $target->id]));
        File::put($directory.'/other-session', serialize([$guardKey => $other->id]));

        try {
            $deleted = app(AccountSessionRevoker::class)->revoke((int) $target->id);
            $this->assertSame(1, $deleted);
            $this->assertFileDoesNotExist($directory.'/target-session');
            $this->assertFileExists($directory.'/other-session');
        } finally {
            File::deleteDirectory($directory);
        }
    }

    public function test_file_session_revoker_can_preserve_the_current_session(): void
    {
        $target = User::query()->where('email', 'principal@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $directory = storage_path('framework/testing-sessions-'.bin2hex(random_bytes(4)));
        File::ensureDirectoryExists($directory);
        config(['session.driver' => 'file', 'session.encrypt' => false, 'session.files' => $directory]);
        $guardKey = Auth::guard('web')->getName();
        File::put($directory.'/current-session', serialize([$guardKey => $target->id]));
        File::put($directory.'/other-session', serialize([$guardKey => $target->id]));

        try {
            $deleted = app(AccountSessionRevoker::class)->revoke((int) $target->id, 'current-session');
            $this->assertSame(1, $deleted);
            $this->assertFileExists($directory.'/current-session');
            $this->assertFileDoesNotExist($directory.'/other-session');
        } finally {
            File::deleteDirectory($directory);
        }
    }
}