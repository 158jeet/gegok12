<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\Logout;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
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

    public function test_principal_sees_only_assigned_institution_usage_not_groupwide_activity(): void
    {
        $assignment = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('r.code', 'PRINCIPAL')
            ->where('ur.status', 'active')
            ->where('r.status', 'active')
            ->whereNotNull('ur.institution_id')
            ->first(['ur.user_id', 'ur.institution_id']);
        $this->assertNotNull($assignment);

        $principal = User::query()->findOrFail($assignment->user_id);
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();

        DB::table('tagore_login_events')->insert([
            'user_id' => $principal->id,
            'institution_id' => $assignment->institution_id,
            'session_fingerprint' => hash('sha256', 'principal-institution-session'),
            'ip_address' => '192.0.2.11',
            'user_agent' => 'Principal acceptance browser',
            'login_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('tagore_login_events')->insert([
            'user_id' => $owner->id,
            'institution_id' => null,
            'session_fingerprint' => hash('sha256', 'owner-groupwide-session'),
            'ip_address' => '192.0.2.12',
            'user_agent' => 'Owner acceptance browser',
            'login_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($principal)->get(route('tagore.reports.usage'))
            ->assertOk()
            ->assertSee($principal->email)
            ->assertDontSee($owner->email);
    }

    public function test_failed_login_and_lockout_events_are_hashed_and_reported(): void
    {
        $teacher = User::query()->where('email', 'teacher@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();

        Route::middleware('web')->get('/__tests/tagore-failed-login-events', function () use ($teacher) {
            event(new Failed('web', $teacher, ['email' => $teacher->email]));
            event(new Lockout(request()));

            return response()->noContent();
        });

        $this->get('/__tests/tagore-failed-login-events?email='.urlencode($teacher->email))->assertNoContent();

        $attempts = DB::table('tagore_login_attempts')->where('user_id', $teacher->id)->orderBy('id')->get();
        $this->assertCount(2, $attempts);
        $this->assertSame('failed', $attempts[0]->event_type);
        $this->assertSame('lockout', $attempts[1]->event_type);
        $this->assertSame(hash('sha256', strtolower($teacher->email)), $attempts[0]->identifier_hash);
        $this->assertSame(hash('sha256', strtolower($teacher->email)), $attempts[1]->identifier_hash);
        $this->assertSame(64, strlen($attempts[0]->identifier_hash));

        $this->actingAs($owner)->get(route('tagore.reports.usage'))
            ->assertOk()
            ->assertSee('Recent failed sign-ins and lockouts')
            ->assertSee($teacher->email);
    }

    public function test_login_analytics_retention_prunes_success_and_failed_events_on_separate_windows(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        DB::table('tagore_login_events')->insert([
            'user_id' => $owner->id,
            'institution_id' => null,
            'session_fingerprint' => hash('sha256', 'old-success-session'),
            'ip_address' => '192.0.2.20',
            'user_agent' => 'Retention test',
            'login_at' => now()->subDays(200),
            'created_at' => now()->subDays(200),
            'updated_at' => now()->subDays(200),
        ]);
        DB::table('tagore_login_events')->insert([
            'user_id' => $owner->id,
            'institution_id' => null,
            'session_fingerprint' => hash('sha256', 'recent-success-session'),
            'ip_address' => '192.0.2.21',
            'user_agent' => 'Retention test',
            'login_at' => now()->subDays(100),
            'created_at' => now()->subDays(100),
            'updated_at' => now()->subDays(100),
        ]);
        DB::table('tagore_login_attempts')->insert([
            'user_id' => $owner->id,
            'institution_id' => null,
            'identifier_hash' => hash('sha256', 'old-failed-identifier'),
            'event_type' => 'failed',
            'guard' => 'web',
            'ip_address' => '192.0.2.22',
            'user_agent' => 'Retention test',
            'attempted_at' => now()->subDays(100),
            'created_at' => now()->subDays(100),
            'updated_at' => now()->subDays(100),
        ]);
        DB::table('tagore_login_attempts')->insert([
            'user_id' => $owner->id,
            'institution_id' => null,
            'identifier_hash' => hash('sha256', 'recent-failed-identifier'),
            'event_type' => 'failed',
            'guard' => 'web',
            'ip_address' => '192.0.2.23',
            'user_agent' => 'Retention test',
            'attempted_at' => now()->subDays(60),
            'created_at' => now()->subDays(60),
            'updated_at' => now()->subDays(60),
        ]);

        Artisan::call('tagore:login-events:prune');

        $this->assertDatabaseMissing('tagore_login_events', ['session_fingerprint' => hash('sha256', 'old-success-session')]);
        $this->assertDatabaseHas('tagore_login_events', ['session_fingerprint' => hash('sha256', 'recent-success-session')]);
        $this->assertDatabaseMissing('tagore_login_attempts', ['identifier_hash' => hash('sha256', 'old-failed-identifier')]);
        $this->assertDatabaseHas('tagore_login_attempts', ['identifier_hash' => hash('sha256', 'recent-failed-identifier')]);
    }
}
