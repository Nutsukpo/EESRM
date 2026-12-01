<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Process subscription lifecycle transitions hourly.
// The command is idempotent and protects each subscription with a row lock.
Schedule::command('subscriptions:process-lifecycle')
    ->hourly()
    ->withoutOverlapping();
