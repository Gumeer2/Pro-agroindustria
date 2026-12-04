<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('shipment-orders:send-daily-report')
    ->dailyAt('09:30')
    ->timezone(config('app.timezone', 'America/Mexico_City'))
    ->withoutOverlapping();
