<?php

/*
|--------------------------------------------------------------------------
| Unified Order History Routes
|--------------------------------------------------------------------------
|
| These routes are prefixed with 'api/v1'.
| These routes use the root namespace 'App\Http\Controllers\Api\V1\Orders'.
|
 */

use App\Http\Controllers\Api\V1\Orders\OrderHistoryController;
use Illuminate\Support\Facades\Route;

/*
 * These routes are prefixed with 'api/v1/orders'.
 * These routes use the middleware group 'auth:sanctum'.
 */
Route::prefix('orders')
    ->middleware(['auth:sanctum', 'throttle:120,1'])
    ->group(function () {
        Route::get('/', [OrderHistoryController::class, 'index']);
    });
