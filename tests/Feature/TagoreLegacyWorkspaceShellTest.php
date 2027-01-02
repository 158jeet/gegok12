<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\Request;
use Tests\TestCase;

class TagoreLegacyWorkspaceShellTest extends TestCase
{
    public function test_provisioned_legacy_admin_and_teacher_accounts_receive_the_shared_workspace_shell(): void
    {
        foreach ([
            ['owner@tagore-demo.local', '/admin/dashboard'],
            ['teacher@tagore-demo.local', '/teacher/dashboard'],
        ] as [$email, $uri]) {
            $user = User::query()->where('email', $email)->firstOrFail();
            $this->app->instance('request', Request::create($uri, 'GET'));
            auth()->logout();
            auth()->login($user);

            $html = view('layouts.app')->render();

            $this->assertStringContainsString('Tagore workspace navigation', $html, $email.' should use the shared shell on '.$uri);
            $this->assertStringContainsString('Open account menu', $html);
        }
    }
}
