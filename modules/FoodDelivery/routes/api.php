<?php

use Illuminate\Support\Facades\Route;
use Modules\FoodDelivery\Http\Controllers\Api\StatusController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\BannerController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\CartController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\CheckoutController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\CuisineController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Driver\FoodDriverCashSettlementController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Driver\FoodDriverSettingsController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Driver\FoodDriverTripOutcomeController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Driver\FoodTripController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\FoodOrderRatingController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\HomeController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\LocationController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\OrderController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\PromoCodeController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\SearchController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\StoreController;

/*
|--------------------------------------------------------------------------
| Food Delivery JSON API
|--------------------------------------------------------------------------
|
| Session-backed routes use the full `web` middleware stack (encrypted cookies,
| session, CSRF for non-exempt paths). Do NOT use StartSession alone here —
| that breaks decryption of the session cookie and can wipe the login session
| when the homepage loads after leaving the cart.
|
| Paths remain under api/v1/food/* so VerifyCsrfToken::$except api/* still applies.
*/
Route::prefix('api/v1/food')
    ->middleware(['web', 'food_delivery_addon'])
    ->group(function () {
        Route::get('/status', StatusController::class)->name('food-delivery.api.status');

        // The routes below are NOT gated by food_delivery_user_web_addon, on purpose:
        // this JSON API is shared by the customer website AND the native mobile app.
        // The website's own pages (user-web.php) already enforce that toggle before
        // ever reaching JS that calls this API, so re-checking it here only served to
        // also block the mobile app, which never goes through user-web.php at all.
        // food_delivery_addon (the overall module toggle) still applies via the outer
        // route group.
        Route::post('/location', [LocationController::class, 'store'])->name('food-delivery.api.location.store');
        Route::get('/location', [LocationController::class, 'show'])->name('food-delivery.api.location.show');

        Route::get('/home', HomeController::class)->name('food-delivery.api.home');
        Route::get('/stores', [StoreController::class, 'index'])->name('food-delivery.api.stores.index');
        Route::get('/stores/{id}', [StoreController::class, 'show'])->name('food-delivery.api.stores.show');
        Route::get('/stores/{id}/menu', [StoreController::class, 'menu'])->name('food-delivery.api.stores.menu');
        Route::get('/stores/{id}/offers', [StoreController::class, 'offers'])->name('food-delivery.api.stores.offers');
        Route::get('/search', SearchController::class)->name('food-delivery.api.search');
        Route::get('/cuisines', [CuisineController::class, 'index'])->name('food-delivery.api.cuisines.index');
        Route::get('/banners', BannerController::class)->name('food-delivery.api.banners');

        Route::middleware(['auth:sanctum'])->group(function () {
            Route::get('/cart', [CartController::class, 'show'])->name('food-delivery.api.cart.show');
            Route::post('/cart/items', [CartController::class, 'storeItem'])->name('food-delivery.api.cart.items.store');
            Route::patch('/cart/items/{id}', [CartController::class, 'updateItem'])->name('food-delivery.api.cart.items.update');
            Route::delete('/cart/items/{id}', [CartController::class, 'destroyItem'])->name('food-delivery.api.cart.items.destroy');
            Route::post('/cart/clear', [CartController::class, 'clear'])->name('food-delivery.api.cart.clear');

            Route::get('/promos', [PromoCodeController::class, 'index'])->name('food-delivery.api.promos.index');
            Route::post('/promos/apply', [PromoCodeController::class, 'apply'])->name('food-delivery.api.promos.apply');

            Route::get('/payment-gateways', [CheckoutController::class, 'paymentGateways'])->name('food-delivery.api.payment-gateways');
            Route::get('/checkout/quote', [CheckoutController::class, 'quote'])->name('food-delivery.api.checkout.quote');
            Route::post('/checkout', [CheckoutController::class, 'store'])->name('food-delivery.api.checkout.store');
            Route::get('/orders', [OrderController::class, 'index'])->name('food-delivery.api.orders.index');
            Route::get('/orders/{orderId}', [CheckoutController::class, 'showOrder'])->name('food-delivery.api.orders.show');
            Route::get('/orders/{orderId}/tracking', [CheckoutController::class, 'showOrderTracking'])->name('food-delivery.api.orders.tracking');
            Route::get('/orders/{orderId}/rating-form', [FoodOrderRatingController::class, 'showForm'])->name('food-delivery.api.orders.rating-form');
            Route::post('/orders/{orderId}/rating', [FoodOrderRatingController::class, 'store'])->name('food-delivery.api.orders.rating');
            Route::get('/orders/{orderId}/cancellation-policy', [CheckoutController::class, 'cancellationPolicy'])->name('food-delivery.api.orders.cancellation-policy');
            Route::post('/orders/{orderId}/cancellation-quote', [CheckoutController::class, 'cancellationQuote'])->name('food-delivery.api.orders.cancellation-quote');
            Route::get('/cancellation-reasons', [CheckoutController::class, 'cancellationReasons'])->name('food-delivery.api.cancellation-reasons');
            Route::post('/orders/{orderId}/cancel', [CheckoutController::class, 'cancelOrder'])->name('food-delivery.api.orders.cancel');
        });

        Route::middleware(['auth:sanctum'])->prefix('driver')->group(function () {
            Route::get('/settings', [FoodDriverSettingsController::class, 'show'])->name('food-delivery.api.driver.settings');
            Route::post('/accept-food-delivery', [FoodDriverSettingsController::class, 'toggleAcceptFoodDelivery'])->name('food-delivery.api.driver.accept-food-delivery');
            Route::get('/trips/{requestId}', [FoodTripController::class, 'show'])->name('food-delivery.api.driver.trips.show');
            Route::get('/cancellation-reasons', [FoodDriverTripOutcomeController::class, 'reasons'])->name('food-delivery.api.driver.cancellation-reasons');
            Route::post('/trips/{requestId}/outcome', [FoodDriverTripOutcomeController::class, 'store'])->name('food-delivery.api.driver.trips.outcome');

            Route::prefix('cash-settlement')->group(function () {
                Route::get('/dashboard', [FoodDriverCashSettlementController::class, 'dashboard'])->name('food-delivery.api.driver.cash-settlement.dashboard');
                Route::get('/ledger', [FoodDriverCashSettlementController::class, 'ledger'])->name('food-delivery.api.driver.cash-settlement.ledger');
                Route::get('/settlements', [FoodDriverCashSettlementController::class, 'settlements'])->name('food-delivery.api.driver.cash-settlement.settlements');
                Route::post('/settlements', [FoodDriverCashSettlementController::class, 'store'])->name('food-delivery.api.driver.cash-settlement.settlements.store');
                Route::post('/settlements/{id}/cancel', [FoodDriverCashSettlementController::class, 'cancel'])->name('food-delivery.api.driver.cash-settlement.settlements.cancel');
            });
        });
    });
