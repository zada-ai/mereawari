<?php

use App\Http\Controllers\Api\StorePortal\AuthController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Shared store-portal mobile login (api/v1/store-portal/*)
|--------------------------------------------------------------------------
|
| One Sanctum login for every module's merchant mobile app. See the
| 'store_portal' registry doc block in config/admin_modules.php for how a
| module plugs into this. Mirrors the shared WEB session login at
| routes/web/store-portal.php, but issues a bearer token and reports which
| module ('vertical') recognized the email instead of redirecting.
*/
Route::prefix('store-portal')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
});
