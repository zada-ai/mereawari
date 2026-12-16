<?php

use App\Http\Controllers\Api\StorePortal\AuthController;
use App\Http\Controllers\Api\StorePortal\RegisterController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Shared store-portal mobile login & registration (api/v1/store-portal/*)
|--------------------------------------------------------------------------
|
| One Sanctum login & registration entry point for every module's merchant
| mobile app. See the 'store_portal' registry doc block in config/admin_modules.php.
*/
Route::prefix('store-portal')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::get('/register-options', [RegisterController::class, 'options']);
    Route::post('/register', [RegisterController::class, 'register'])->middleware('throttle:10,1');
});
