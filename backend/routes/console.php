<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('jobs:check-driver-departures')->everyMinute()->withoutOverlapping();
Schedule::command('tokens:prune-expired')->dailyAt('03:15')->withoutOverlapping();
Schedule::command('privacy:anonymize')->dailyAt('02:45')->withoutOverlapping();
// Heartbeat for app:production-readiness: proves the cron entry for schedule:run exists.
Schedule::call(fn () => \Illuminate\Support\Facades\Cache::forever('scheduler:last_run', now()->toIso8601String()))
    ->name('scheduler-heartbeat')->everyMinute();

Schedule::command('crm:check-documents')->dailyAt('08:00')->withoutOverlapping();
