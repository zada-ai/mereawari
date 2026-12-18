<?php

use App\Http\Controllers\Api\V1\Integration\JadidKhataSyncController;
use App\Http\Middleware\VerifyJadidKhataRequest;
use Illuminate\Support\Facades\Route;

Route::prefix('integrations/jadid-khata')
    ->middleware([VerifyJadidKhataRequest::class, 'throttle:120,1'])
    ->group(function () {
        Route::post('ping', [JadidKhataSyncController::class, 'ping']);
        Route::post('categories/sync', [JadidKhataSyncController::class, 'syncCategories']);
        Route::post('products/sync', [JadidKhataSyncController::class, 'syncProducts']);
        Route::post('stock/sync', [JadidKhataSyncController::class, 'syncStock']);
        Route::delete('categories/{jkId}', [JadidKhataSyncController::class, 'deleteCategory']);
        Route::delete('products/{jkId}', [JadidKhataSyncController::class, 'deleteProduct']);
    });
