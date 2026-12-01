<?php

namespace App\Providers;

use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use App\Observers\TeacherProfileObserver;
use App\Observers\AcademicYearObserver;
use App\Observers\StandardLinkObserver;
use Illuminate\Support\ServiceProvider;

use App\Observers\UserprofileObserver;

use Laravel\Dusk\DuskServiceProvider;
use App\Observers\HomeworkObserver;
use App\Observers\BulletinObserver;

use App\Observers\SchoolObserver;
use App\Observers\EventObserver;
use App\Observers\TaskObserver;
use App\Observers\UserObserver;

use App\Models\TeacherProfile;
use App\Models\AcademicYear;
use App\Models\StandardLink;

use App\Models\Userprofile;

use App\Models\Bulletin;

use App\Models\Homework;
use App\Models\Setting;
use App\Models\Events;
use App\Models\School;

use App\Models\User;
use App\Models\Task;
use Schema;
use Config;
use App;
use Illuminate\Pagination\Paginator;
// Importing DuskServiceProvider class

class AppServiceProvider extends ServiceProvider {
    /**
    * Bootstrap any application services.
    *
    * @return void
    */

    public function boot() {

        // Bind each web login to the user's current security version.
        Event::listen(Login::class, function (Login $event): void {
            $request = request();
            if ($request->hasSession()) {
                $request->session()->put('tagore_auth_version', (int) ($event->user->auth_version ?? 1));

                try {
                    if (Schema::hasTable('tagore_login_events')) {
                        $institutionIds = Schema::hasTable('tagore_user_roles')
                            ? DB::table('tagore_user_roles')->where('user_id', $event->user->id)->where('status', 'active')
                                ->whereNotNull('institution_id')->distinct()->pluck('institution_id')
                            : collect();
                        $fingerprint = hash('sha256', $request->session()->getId());
                        DB::table('tagore_login_events')->insert([
                            'user_id' => $event->user->id,
                            'institution_id' => $institutionIds->count() === 1 ? (int) $institutionIds->first() : null,
                            'session_fingerprint' => $fingerprint,
                            'ip_address' => $request->ip(),
                            'user_agent' => substr((string) $request->userAgent(), 0, 512),
                            'login_at' => now(),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $request->session()->put('tagore_login_event_fingerprint', $fingerprint);
                    }
                } catch (\Throwable $exception) {
                    report($exception);
                }
            }
        });

        Event::listen(Logout::class, function (Logout $event): void {
            $request = request();
            if (!$event->user || !$request->hasSession()) {
                return;
            }

            try {
                $fingerprint = $request->session()->get('tagore_login_event_fingerprint');
                if ($fingerprint && Schema::hasTable('tagore_login_events')) {
                    DB::table('tagore_login_events')
                        ->where('user_id', $event->user->id)
                        ->where('session_fingerprint', $fingerprint)
                        ->whereNull('logout_at')
                        ->update(['logout_at' => now(), 'updated_at' => now()]);
                }
                $request->session()->forget('tagore_login_event_fingerprint');
            } catch (\Throwable $exception) {
                report($exception);
            }
        });

        Event::listen(Failed::class, function (Failed $event): void {
            try {
                $identifier = (string) ($event->credentials['email'] ?? $event->credentials['username'] ?? $event->credentials['mobile_no'] ?? '');
                $user = $event->user instanceof User ? $event->user : null;
                $this->recordTagoreLoginAttempt($user, $identifier, request(), 'failed', (string) $event->guard);
            } catch (\Throwable $exception) {
                report($exception);
            }
        });

        Event::listen(Lockout::class, function (Lockout $event): void {
            try {
                $request = $event->request;
                $identifier = (string) ($request->input('email') ?? $request->input('username') ?? $request->input('mobile_no') ?? '');
                $user = $identifier !== ''
                    ? User::query()->where(function ($query) use ($identifier) {
                        $query->where('email', $identifier)->orWhere('mobile_no', $identifier);
                    })->first()
                    : null;
                $this->recordTagoreLoginAttempt($user, $identifier, $request, 'lockout', 'web');
            } catch (\Throwable $exception) {
                report($exception);
            }
        });

        // Keep the public Olympiad form and submission limits in separate buckets.
        // Laravel's legacy throttle:N,1 middleware keys by client IP alone, so
        // GET page refreshes could otherwise consume the POST submission allowance.
        RateLimiter::for('olympiad-register-get', function (Request $request) {
            return Limit::perMinute(30)->by('olympiad-register-get:'.$request->ip());
        });
        RateLimiter::for('olympiad-register-post', function (Request $request) {
            return Limit::perMinute(5)->by('olympiad-register-post:'.$request->ip());
        });

        if (app()->environment('production') && !app()->runningInConsole()) {
            $host = request()->getHost();
            if (!in_array($host, ['localhost', '127.0.0.1'])) {
                \URL::forceScheme('https');
            }
        }
     Validator::extend('check_logoutdevice_id', function ($attribute, $value, $parameters, $validator)
        {
            $inputs = $validator->getData();
            $email = $inputs['email'];
            $user = User::where('mobile_no', $email)->where('usergroup_id',7)->first();

            if ($user!=null)
            {
                if ($user->device_id == null)
                {

                    return true;
                }
                return false;
            }
        });

        Validator::extend('teacher_logoutdevice_id', function ($attribute, $value, $parameters, $validator)
        {
            $inputs = $validator->getData();
            $email = $inputs['email'];
            $user = User::where('mobile_no', $email)->where('usergroup_id',5)->first();

            if ($user!=null)
            {
                if ($user->device_id == null)
                {

                    return true;
                }
                return false;
            }
        });

        Events::observe( EventObserver::class );
        Bulletin::observe( BulletinObserver::class );
        Homework::observe( HomeworkObserver::class );
        Userprofile::observe( UserprofileObserver::class );
        TeacherProfile::observe( TeacherProfileObserver::class );
        School::observe( SchoolObserver::class );



        StandardLink::observe(StandardLinkObserver::class);
        User::observe(UserObserver::class);
        Task::observe(TaskObserver::class);
        AcademicYear::observe(AcademicYearObserver::class); //new

        //hide to receive mail
        if ( version_compare( PHP_VERSION, '7.2.0', '>=' ) ) {
            // Ignores notices and reports all other kinds... and warnings
            error_reporting( E_ALL ^ E_NOTICE ^ E_WARNING );
            // error_reporting( E_ALL ^ E_WARNING );
            // Maybe this is enough
        }
        //

        // Test requests must not depend on the legacy settings table during application boot.
        // Keep this guard scoped to the isolated testing environment only.
        if ( app()->environment('testing') ) {
            Paginator::useBootstrap();
            return;
        }

        // Skip database operations if app is not installed yet
        if ( !file_exists( storage_path( 'installed' ) ) || !file_exists( base_path( '.env' ) ) ) {
            return;
        }

        if ( !\App::runningInConsole() && count( Schema::getColumnListing( 'settings' ) ) ) {

            // Settings are read once per cache window instead of hitting the database
            // on every web request. This keeps the legacy GegoK12 settings system
            // from becoming a permanent query on the Tagore request path.
            $settings = Cache::remember('gegok12.settings.map', now()->addMinutes(5), function () {
                return Setting::query()->pluck('value', 'key')->all();
            });

            foreach ( $settings as $key => $value ) {
                Config::set( 'settings.'.$key, $value );
            }
        }

        Paginator::useBootstrap();
    }

    /**
    * Register any application services.
    *
    * @return void
    */
    public function register() {
        $this->app->singleton(\App\Services\Kobo\KoboClient::class, function () {
            return new \App\Services\Kobo\KoboClient(
                config('kobo.base_url'),
                config('kobo.api_token'),
                config('kobo.timeout', 30),
            );
        });
    }

    private function recordTagoreLoginAttempt(?User $user, string $identifier, Request $request, string $eventType, string $guard): void
    {
        if (!Schema::hasTable('tagore_login_attempts')) {
            return;
        }

        $institutionIds = collect();
        if ($user && Schema::hasTable('tagore_user_roles')) {
            $institutionIds = DB::table('tagore_user_roles')
                ->where('user_id', $user->id)
                ->where('status', 'active')
                ->whereNotNull('institution_id')
                ->where(function ($query) {
                    $query->whereNull('start_date')->orWhereDate('start_date', '<=', today());
                })
                ->where(function ($query) {
                    $query->whereNull('end_date')->orWhereDate('end_date', '>=', today());
                })
                ->distinct()
                ->pluck('institution_id');
        }

        $normalizedIdentifier = mb_strtolower(trim($identifier));
        DB::table('tagore_login_attempts')->insert([
            'user_id' => $user?->id,
            'institution_id' => $institutionIds->count() === 1 ? (int) $institutionIds->first() : null,
            'identifier_hash' => $normalizedIdentifier !== '' ? hash('sha256', $normalizedIdentifier) : null,
            'event_type' => $eventType,
            'guard' => substr($guard, 0, 32),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 512),
            'attempted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
