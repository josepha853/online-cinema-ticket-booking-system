<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('cinema:release-expired-seat-holds')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('cinema:scan-fraud')
    ->everyFiveMinutes()
    ->withoutOverlapping();
