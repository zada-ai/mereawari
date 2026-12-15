<?php

use Illuminate\Support\Facades\Route;
use Modules\Pharmacy\Http\Controllers\UserWeb\CartPageController;
use Modules\Pharmacy\Http\Controllers\UserWeb\CheckoutPageController;
use Modules\Pharmacy\Http\Controllers\UserWeb\CustomerAuthPageController;
use Modules\Pharmacy\Http\Controllers\UserWeb\CustomerProfileController;
use Modules\Pharmacy\Http\Controllers\UserWeb\PharmacyCustomerAuthController;
use Modules\Pharmacy\Http\Controllers\UserWeb\HomeController;
use Modules\Pharmacy\Http\Controllers\UserWeb\SearchPageController;
use Modules\Pharmacy\Http\Controllers\UserWeb\StoreDetailController;
use Modules\Pharmacy\Http\Controllers\UserWeb\StoreListController;

Route::prefix('pharmacy-delivery')
    ->middleware(['web', 'pharmacy_addon', 'pharmacy_user_web_addon'])
    ->group(function () {
        Route::get('/', [HomeController::class, 'index'])
            ->name('pharmacy-delivery.user-web.home');

        Route::get('/stores', [StoreListController::class, 'index'])
            ->name('pharmacy-delivery.user-web.stores.index');

        Route::get('/stores/{slug}', [StoreDetailController::class, 'show'])
            ->name('pharmacy-delivery.user-web.stores.show');

        Route::get('/search', SearchPageController::class)
            ->name('pharmacy-delivery.user-web.search');

        Route::get('/login', [CustomerAuthPageController::class, 'showLogin'])
            ->name('pharmacy-delivery.user-web.login');

        Route::prefix('auth')->group(function () {
            Route::get('/csrf-token', [PharmacyCustomerAuthController::class, 'csrfToken'])->name('pharmacy-delivery.user-web.auth.csrf-token');
            Route::post('/send-otp', [PharmacyCustomerAuthController::class, 'sendOtp'])->name('pharmacy-delivery.user-web.auth.send-otp');
            Route::post('/verify-otp', [PharmacyCustomerAuthController::class, 'verifyOtp'])->name('pharmacy-delivery.user-web.auth.verify-otp');
            Route::post('/validate-mobile', [PharmacyCustomerAuthController::class, 'validateMobile'])->name('pharmacy-delivery.user-web.auth.validate-mobile');
            Route::post('/login', [PharmacyCustomerAuthController::class, 'login'])->name('pharmacy-delivery.user-web.auth.login');
            Route::post('/register', [PharmacyCustomerAuthController::class, 'register'])->name('pharmacy-delivery.user-web.auth.register');
            Route::post('/logout', [PharmacyCustomerAuthController::class, 'logout'])->name('pharmacy-delivery.user-web.auth.logout');
        });

        Route::get('/profile', [CustomerProfileController::class, 'show'])
            ->name('pharmacy-delivery.user-web.profile');
        Route::post('/profile', [CustomerProfileController::class, 'update'])
            ->name('pharmacy-delivery.user-web.profile.update');

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/cart', [CartPageController::class, 'index'])
                ->name('pharmacy-delivery.user-web.cart');

            Route::get('/checkout', [CheckoutPageController::class, 'index'])
                ->name('pharmacy-delivery.user-web.checkout');

            Route::get('/orders', [CheckoutPageController::class, 'orderHistory'])
                ->name('pharmacy-delivery.user-web.orders.index');

            Route::get('/orders/{orderId}', [CheckoutPageController::class, 'showOrder'])
                ->name('pharmacy-delivery.user-web.orders.show');
        });
    });
