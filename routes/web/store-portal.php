<?php

use App\Http\Controllers\StorePortal\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Shared store portal login
|--------------------------------------------------------------------------
|
| One login screen for every module's merchant store portal. See the
| 'store_portal' registry doc block in config/admin_modules.php for how a
| module plugs into this. Each module keeps its own dashboard/orders/etc.
| routes (e.g. modules/FoodDelivery/routes/store-portal.php) untouched —
| this file only owns the shared front door.
*/
Route::prefix('store')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])
        ->middleware('guest')
        ->name('store-portal.login');
    Route::post('/login', [AuthController::class, 'login'])
        ->middleware('guest')
        ->name('store-portal.login.submit');
});
