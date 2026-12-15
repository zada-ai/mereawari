<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

/*
|--------------------------------------------------------------------------
| Console Routes
|--------------------------------------------------------------------------
|
| This file is where you may define all of your Closure based console
| commands. Each Closure is bound to a command instance allowing a
| simple approach to interacting with each command's IO methods.
|
*/

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Scheduled Commands (Laravel 11/12)
|--------------------------------------------------------------------------
*/

Schedule::command('drivers:totrip')
    ->everyMinute();

Schedule::command('assign_drivers:for_regular_rides')
    ->everyMinute();

Schedule::command('assign_drivers:for_schedule_rides')
    ->everyFiveMinutes();

Schedule::command('offline:drivers')
    ->everyFiveMinutes();

Schedule::command('notify:document:expires')
    ->daily();

Schedule::command('expire:subscription')
    ->everyFiveMinutes();

Schedule::command('clear:otp')
    ->everyFiveMinutes();

Schedule::command('cancel:request')
    ->everyMinute();

Schedule::command('food-delivery:cancel-unpaid-orders')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('food-delivery:cancel-unaccepted-orders')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('food-delivery:process-store-payouts')
    ->dailyAt('02:00')
    ->withoutOverlapping();

Schedule::command('food-delivery:remind-cod-settlements')
    ->hourly()
    ->withoutOverlapping();

Schedule::command('ondemand-shuttle:cancel-unmatched')
    ->everyMinute()
    ->withoutOverlapping();

Schedule::command('promotion:deactivate-expired')
    ->everyMinute();

Schedule::command('demo:approve-driver-documents')
        ->everyFiveMinutes()
        ->withoutOverlapping();

Schedule::command('demo:approve-owner-documents')
    ->everyFiveMinutes()
    ->withoutOverlapping();

Schedule::command('demo:approve-user-documents')
    ->everyFiveMinutes()
    ->withoutOverlapping();

/*
|--------------------------------------------------------------------------
| install:mark-installed
|--------------------------------------------------------------------------
| The installer routes are only served until the installation is recorded locally (storage/installed).
| Existing installations run this once after updating (the migration below also does it automatically).
*/
Artisan::command('install:mark-installed', function () {
    \App\Support\InstallState::markInstalled();
    $this->info('Installation recorded: ' . \App\Support\InstallState::markerPath());
})->purpose('Record that the application is already installed (disables the web installer)');
