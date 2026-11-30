<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Automatically purge expired & consumed password reset tokens every 15 minutes
Schedule::command('auth:purge-expired-reset-tokens')
    ->everyFifteenMinutes()
    ->withoutOverlapping();
