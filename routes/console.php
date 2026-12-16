<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Offline Native Desktop Synchronization Engine
// Strictly desktop-only: never let shared-host cPanel cron run sync:run against live cloud MySQL.
use App\Support\DesktopRuntime;
use Illuminate\Support\Facades\Schedule;

if (DesktopRuntime::isDesktop()) {
    Schedule::command('sync:run')->everyMinute()->withoutOverlapping(5);
}
Schedule::command('subscriptions:check-expiring')->dailyAt('08:00');