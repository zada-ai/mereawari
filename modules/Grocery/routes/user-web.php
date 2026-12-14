<?php

use Illuminate\Support\Facades\Route;
use Modules\Grocery\Http\Controllers\UserWeb\CartPageController;
use Modules\Grocery\Http\Controllers\UserWeb\CheckoutPageController;
use Modules\Grocery\Http\Controllers\UserWeb\CustomerAuthPageController;
use Modules\Grocery\Http\Controllers\UserWeb\CustomerProfileController;
use Modules\Grocery\Http\Controllers\UserWeb\GroceryCustomerAuthController;
use Modules\Grocery\Http\Controllers\UserWeb\HomeController;
use Modules\Grocery\Http\Controllers\UserWeb\SearchPageController;
use Modules\Grocery\Http\Controllers\UserWeb\StoreDetailController;
use Modules\Grocery\Http\Controllers\UserWeb\StoreListController;

Route::prefix('grocery-delivery')
    ->middleware(['web', 'grocery_addon', 'grocery_user_web_addon'])
    ->group(function () {
        Route::get('/', [HomeController::class, 'index'])
            ->name('grocery-delivery.user-web.home');

        Route::get('/stores', [StoreListController::class, 'index'])
            ->name('grocery-delivery.user-web.stores.index');

        Route::get('/stores/{slug}', [StoreDetailController::class, 'show'])
            ->name('grocery-delivery.user-web.stores.show');

        Route::get('/search', SearchPageController::class)
            ->name('grocery-delivery.user-web.search');

        Route::get('/login', [CustomerAuthPageController::class, 'showLogin'])
            ->name('grocery-delivery.user-web.login');

        Route::prefix('auth')->group(function () {
            Route::get('/csrf-token', [GroceryCustomerAuthController::class, 'csrfToken'])->name('grocery-delivery.user-web.auth.csrf-token');
            Route::post('/send-otp', [GroceryCustomerAuthController::class, 'sendOtp'])->name('grocery-delivery.user-web.auth.send-otp');
            Route::post('/verify-otp', [GroceryCustomerAuthController::class, 'verifyOtp'])->name('grocery-delivery.user-web.auth.verify-otp');
            Route::post('/validate-mobile', [GroceryCustomerAuthController::class, 'validateMobile'])->name('grocery-delivery.user-web.auth.validate-mobile');
            Route::post('/login', [GroceryCustomerAuthController::class, 'login'])->name('grocery-delivery.user-web.auth.login');
            Route::post('/register', [GroceryCustomerAuthController::class, 'register'])->name('grocery-delivery.user-web.auth.register');
            Route::post('/logout', [GroceryCustomerAuthController::class, 'logout'])->name('grocery-delivery.user-web.auth.logout');
        });

        Route::get('/profile', [CustomerProfileController::class, 'show'])
            ->name('grocery-delivery.user-web.profile');
        Route::post('/profile', [CustomerProfileController::class, 'update'])
            ->name('grocery-delivery.user-web.profile.update');

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/cart', [CartPageController::class, 'index'])
                ->name('grocery-delivery.user-web.cart');

            Route::get('/checkout', [CheckoutPageController::class, 'index'])
                ->name('grocery-delivery.user-web.checkout');

            Route::get('/orders', [CheckoutPageController::class, 'orderHistory'])
                ->name('grocery-delivery.user-web.orders.index');

            Route::get('/orders/{orderId}', [CheckoutPageController::class, 'showOrder'])
                ->name('grocery-delivery.user-web.orders.show');
        });
    });
