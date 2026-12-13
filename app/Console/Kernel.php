<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     *
     * @var array
     */
    protected $commands = [
        //

        //Test
            \App\Console\Commands\Test\CheckEnv::class,
            \App\Console\Commands\Test\CheckTest::class,
            \App\Console\Commands\Test\CheckPushNotification::class,

        //
            \App\Console\Commands\CheckSubscription::class,
            \App\Console\Commands\CheckSubscriptionExpired::class,
            \App\Console\Commands\CheckMail::class,
            \App\Console\Commands\CheckSms::class,
            \App\Console\Commands\CheckBirthday::class,
            \App\Console\Commands\CheckAnniversary::class,
            \App\Console\Commands\CheckBirthdayReminder::class,
            \App\Console\Commands\CheckNotification::class,
            \App\Console\Commands\CheckWebNotification::class,
            \App\Console\Commands\CheckSendMail::class,
            \App\Console\Commands\CheckTask::class,
            \App\Console\Commands\GenerateTagoreRecurringTasks::class,
            \App\Console\Commands\KoboSyncCommand::class,
            \App\Console\Commands\ArchiveClosedTagoreFeeYears::class,
            \App\Console\Commands\GenerateTagoreHostelFees::class,
            \App\Console\Commands\SendTagoreLibraryOverdueNotices::class,
            \App\Console\Commands\SendTagoreDailyAttendanceNotices::class,
            \App\Console\Commands\SendTagoreCampaigns::class,
            \App\Console\Commands\RunTagoreAutomations::class,
            \App\Console\Commands\GenerateTagoreOperationalAudits::class,
            \App\Console\Commands\VerifyTagoreOperationalAudits::class,
            \App\Console\Commands\EscalateTagoreOperationalAudits::class,
            \App\Console\Commands\BootstrapTagoreOwner::class,
            \App\Console\Commands\PruneTagoreLoginEvents::class,
            \App\Console\Commands\Tagore\PublishScheduledWebsitePages::class,

            \App\Console\Commands\DataSeeder\SeedAttendance::class,

            \App\Console\Commands\AddStandard::class,
            \App\Console\Commands\Addon\InstallAlumniModule::class,
            \App\Console\Commands\Addon\InstallCertificateModule::class,
            \App\Console\Commands\Addon\InstallChatModule::class,
            \App\Console\Commands\Addon\InstallExamModule::class,
            \App\Console\Commands\Addon\InstallFeeModule::class,
            \App\Console\Commands\Addon\InstallInventoryModule::class,
            \App\Console\Commands\Addon\InstallQuizModule::class,
            \App\Console\Commands\Addon\InstallTimetableModule::class,
            \App\Console\Commands\Addon\InstallTransportModule::class,
            \App\Console\Commands\Addon\InstallVideoroomModule::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // $schedule->command('inspire')
        //          ->hourly();

        $schedule->command('gego:checksubscription')
                 ->daily()
                 ->withoutOverlapping();

        $schedule->command('gego:checksubscriptionexpired')
                 ->daily()
                 ->withoutOverlapping();

        $schedule->command('gego:checkbirthday')
                 ->daily()
                 ->withoutOverlapping();
                 
         $schedule->command('gego:checkbirthdayreminder')
                 ->daily()
                 ->withoutOverlapping();         

        $schedule->command('gego:checkanniversary')
                 ->daily()
                 ->withoutOverlapping(); 

        $schedule->command('tagore:generate-recurring-tasks')
                 ->everyMinute()
                 ->withoutOverlapping();

        $schedule->command('tagore:archive-closed-fees')->dailyAt('02:15')->withoutOverlapping();
        $schedule->command('tagore:hostel-fees:generate')->dailyAt('01:20')->withoutOverlapping();
        $schedule->command('tagore:library:overdue-notices')->dailyAt('08:00')->withoutOverlapping();
        $schedule->command('tagore:attendance:absence-notices')->dailyAt('10:45')->withoutOverlapping();
        $schedule->command('tagore:attendance:absence-notices')->dailyAt('15:45')->withoutOverlapping();
        $schedule->command('tagore:attendance:late-arrival-notices')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('tagore:send-campaigns')->everyMinute()->withoutOverlapping();
        $schedule->command('tagore:communication:reconcile-costs')->hourlyAt(15)->withoutOverlapping();
        $schedule->command('tagore:login-events:prune --days=180 --failed-days=90')->dailyAt('02:45')->withoutOverlapping();
        $schedule->command('tagore:run-automations')->everyMinute()->withoutOverlapping();
        $schedule->command('tagore:audits:generate')->dailyAt('00:05')->withoutOverlapping();
        $schedule->command('tagore:audits:escalate')->hourly()->withoutOverlapping();
        $schedule->command('tagore:website:publish-scheduled')->everyMinute()->withoutOverlapping();

        if (config('kobo.api_token') && config('kobo.asset_uid')) {
            $schedule->command('kobo:sync')
                     ->everyFiveMinutes()
                     ->withoutOverlapping();
        }


        $schedule->command('gego:checktask')
                 ->everyMinute()
                 ->withoutOverlapping();

        $schedule->command('gego:checknotification')
                 ->hourly()
                 ->withoutOverlapping();

        $schedule->command('gego:checksms')
                 ->hourly()
                 ->withoutOverlapping();

        $schedule->command('gego:checkmail')
                 ->hourly()
                 ->withoutOverlapping();

        $schedule->command('gego:checksendmail')
                 ->everyMinute()
                 ->withoutOverlapping();
                 
        $schedule->command('gego:checkwebnotification')
                 ->everyMinute()
                 ->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');

        require base_path('routes/console.php');
    }
}
