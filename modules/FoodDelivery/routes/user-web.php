<?php

use Illuminate\Support\Facades\Route;
use Modules\FoodDelivery\Http\Controllers\UserWeb\CartPageController;
use Modules\FoodDelivery\Http\Controllers\UserWeb\CheckoutPageController;
use Modules\FoodDelivery\Http\Controllers\UserWeb\CustomerAuthPageController;
use Modules\FoodDelivery\Http\Controllers\UserWeb\CustomerProfileController;
use Modules\FoodDelivery\Http\Controllers\UserWeb\FoodCustomerAuthController;
use Modules\FoodDelivery\Http\Controllers\UserWeb\HomeController;
use Modules\FoodDelivery\Http\Controllers\UserWeb\RestaurantController;
use Modules\FoodDelivery\Http\Controllers\UserWeb\SearchPageController;
use Modules\FoodDelivery\Http\Controllers\UserWeb\StoreDetailController;

Route::prefix('food-delivery')
    ->middleware(['web', 'food_delivery_addon', 'food_delivery_user_web_addon'])
    ->group(function () {
        Route::get('/', [HomeController::class, 'index'])
            ->name('food-delivery.user-web.home');

        Route::get('/restaurants', [RestaurantController::class, 'index'])
            ->name('food-delivery.user-web.restaurants.index');

        Route::get('/search', SearchPageController::class)
            ->name('food-delivery.user-web.search');

        Route::get('/restaurants/{slug}', [StoreDetailController::class, 'show'])
            ->name('food-delivery.user-web.restaurants.show');

        Route::get('/open-restaurant/{id}', [StoreDetailController::class, 'showById'])
            ->where('id', '[0-9]+')
            ->name('food-delivery.user-web.restaurants.show-by-id');

        Route::get('/login', [CustomerAuthPageController::class, 'showLogin'])
            ->name('food-delivery.user-web.login');

        Route::prefix('auth')->group(function () {
            Route::get('/csrf-token', [FoodCustomerAuthController::class, 'csrfToken'])->name('food-delivery.user-web.auth.csrf-token');
            Route::post('/send-otp', [FoodCustomerAuthController::class, 'sendOtp'])->name('food-delivery.user-web.auth.send-otp');
            Route::post('/verify-otp', [FoodCustomerAuthController::class, 'verifyOtp'])->name('food-delivery.user-web.auth.verify-otp');
            Route::post('/validate-mobile', [FoodCustomerAuthController::class, 'validateMobile'])->name('food-delivery.user-web.auth.validate-mobile');
            Route::post('/login', [FoodCustomerAuthController::class, 'login'])->name('food-delivery.user-web.auth.login');
            Route::post('/register', [FoodCustomerAuthController::class, 'register'])->name('food-delivery.user-web.auth.register');
            Route::post('/logout', [FoodCustomerAuthController::class, 'logout'])->name('food-delivery.user-web.auth.logout');
        });

        Route::get('/profile', [CustomerProfileController::class, 'show'])
            ->name('food-delivery.user-web.profile');
        Route::post('/profile', [CustomerProfileController::class, 'update'])
            ->name('food-delivery.user-web.profile.update');

        Route::middleware('auth:sanctum')->group(function () {
            Route::get('/order/cart', [CartPageController::class, 'index'])
                ->name('food-delivery.user-web.cart');

            Route::get('/checkout', [CheckoutPageController::class, 'index'])
                ->name('food-delivery.user-web.checkout');

            Route::get('/orders', [CheckoutPageController::class, 'orderHistory'])
                ->name('food-delivery.user-web.orders.index');

            Route::get('/orders/{orderId}', [CheckoutPageController::class, 'showOrder'])
                ->name('food-delivery.user-web.orders.show');

            Route::get('/payment/success/{orderId}', [CheckoutPageController::class, 'paymentSuccess'])
                ->name('food-delivery.user-web.payment.success');
        });
    });
