<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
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

// Yesterday's statistics are rolled up each morning, before the old logs and messages are pruned (§8).
Schedule::command('stats:rollup')->dailyAt('00:10')->timezone(config()->string('platform.stats.time_zone', 'UTC'));

// Old update logs are pruned daily, as messages are (§8).
Schedule::command('model:prune')->daily();

// The health checks run every five minutes. An alert goes out for each one that fails (§8).
Schedule::command('health:check')->everyFiveMinutes()->withoutOverlapping();

// The scheduler's own heartbeat. The health check reads it to tell whether the scheduler is running (§8).
Schedule::call(fn () => Cache::forever('scheduler:last_run', now()->toIso8601String()))
    ->everyMinute()
    ->name('scheduler-heartbeat');

// Export files are deleted a day after they were made (§9).
Schedule::command('exports:prune')->hourly();

// Scheduled plugin tasks are queued each minute, for the bots where their cron expression is due (§9).
Schedule::command('plugins:run-tasks')->everyMinute()->withoutOverlapping();
