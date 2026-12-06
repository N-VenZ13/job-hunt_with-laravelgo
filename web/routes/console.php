<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// The app stores and schedules in UTC; without the timezone this would run
// at 07:00 UTC, which is 14:00 in Jakarta.
Schedule::command('alerts:send-daily')
    ->dailyAt('07:00')
    ->timezone(config('app.display_timezone'));
