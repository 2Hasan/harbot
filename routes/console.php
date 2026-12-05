<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Messages older than the retention period are deleted once a day (§5). The scheduler must run every minute (cron or schedule:work).
Schedule::command('messages:prune')->daily();

// Every active bot's webhook is checked every five minutes, and an alert goes out for an error or a growing queue (§6).
Schedule::command('bot:check-webhooks')->everyFiveMinutes();

// Scheduled broadcasts start when they fall due, and recipients whose send never finished are closed (§7).
Schedule::command('broadcasts:dispatch-due')->everyMinute()->withoutOverlapping();

// A daily backup of the database and storage/plugins, and the retention policy that goes with it (§6).
Schedule::command('backup:run')->dailyAt('02:30');
Schedule::command('backup:clean')->dailyAt('03:00');
