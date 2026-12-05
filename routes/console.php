<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Messages older than the retention period are deleted once a day (§5). The scheduler must run every minute (cron or schedule:work).
Schedule::command('messages:prune')->daily();
