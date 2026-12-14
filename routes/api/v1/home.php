<?php

/*
|--------------------------------------------------------------------------
| Home Screen Routes
|--------------------------------------------------------------------------
|
| These routes are prefixed with 'api/v1'. Public like store browsing: the answer depends on a location, not a login.
|
 */

use App\Http\Controllers\Api\V1\Home\HomeHubsController;
use App\Http\Controllers\Api\V1\Home\HomeOffersController;
use Illuminate\Support\Facades\Route;

Route::prefix('home')
    ->middleware('throttle:60,1')
    ->group(function () {
        Route::get('hubs', [HomeHubsController::class, 'index'])->name('home.hubs');
        Route::get('offers', [HomeOffersController::class, 'index'])->name('home.offers');
    });
