<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Schedule automatic QuickBooks token refresh
// Runs every hour to check and refresh tokens that are about to expire
Schedule::command('quickbooks:refresh-token')
    ->hourly()
    ->withoutOverlapping()
    ->runInBackground();
