<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('payments:reconcile-pending --limit=100 --hours=168')
    ->everyFiveMinutes()
    ->withoutOverlapping(4)
    ->onOneServer();

Schedule::command('cou:send-notifications')
    ->everyMinute()
    ->withoutOverlapping(2)
    ->onOneServer();

Schedule::command('social:publish-due')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer();

Schedule::command('audit:archive')
    ->monthlyOn(1, '02:00')
    ->withoutOverlapping(120)
    ->onOneServer();

// Daily (and, on Mondays, weekly) summary emails for members who chose them in their notification settings.
Schedule::command('notifications:send-digests')
    ->dailyAt('07:00')
    ->timezone((string) config('cou_youth.engagement_timezone', 'Africa/Kampala'))
    ->withoutOverlapping(30)
    ->onOneServer();

// Online backups, when switched on in Admin > Settings > Backups. The command itself
// skips days that are not due (weekly backups run on Mondays).
Schedule::command('cou:backup-online')
    ->dailyAt('02:30')
    ->timezone((string) config('cou_youth.engagement_timezone', 'Africa/Kampala'))
    ->withoutOverlapping(120)
    ->onOneServer();

// Birthday greetings to youth (Admin > Birthdays). Re-running the same day greets nobody twice.
Schedule::command('birthdays:send')
    ->dailyAt('08:00')
    ->timezone((string) config('cou_youth.engagement_timezone', 'Africa/Kampala'))
    ->withoutOverlapping(60)
    ->onOneServer();
