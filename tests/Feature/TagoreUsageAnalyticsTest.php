<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TagoreUsageAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_view_group_login_and_communication_usage_while_teacher_cannot(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institutionId = DB::table('tagore_user_roles')
            ->where('user_id', $teacher->id)
            ->where('status', 'active')
            ->whereNotNull('institution_id')
            ->value('institution_id');
        $this->assertNotNull($institutionId);

        DB::table('tagore_login_events')->insert([
            'user_id' => $teacher->id,
            'institution_id' => $institutionId,
            'session_fingerprint' => hash('sha256', 'usage-test-session'),
            'ip_address' => '192.0.2.10',
            'user_agent' => 'Acceptance test browser',
            'login_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($owner)->get(route('tagore.reports.usage'))
            ->assertOk()
            ->assertSee('Usage and login analytics')
            ->assertSee($teacher->name)
            ->assertSee($teacher->email);

        $this->actingAs($teacher)->get(route('tagore.reports.usage'))->assertForbidden();
    }

    public function test_login_and_logout_events_record_a_hashed_session_fingerprint(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();

        Route::middleware('web')->get('/__tests/tagore-login-logout-event', function () use ($owner) {
            event(new Login('web', $owner, false));
            event(new Logout('web', $owner));

            return response()->noContent();
        });

        $this->actingAs($owner)->get('/__tests/tagore-login-logout-event')->assertNoContent();

        $event = DB::table('tagore_login_events')->where('user_id', $owner->id)->latest('id')->first();
        $this->assertNotNull($event);
        $this->assertSame(64, strlen($event->session_fingerprint));
        $this->assertNotNull($event->logout_at);
        $this->assertNotSame('usage-test-session', $event->session_fingerprint);
    }
}
