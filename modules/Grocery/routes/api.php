<?php

use Illuminate\Support\Facades\Route;
use Modules\Grocery\Http\Controllers\Api\StatusController;
use Modules\Grocery\Http\Controllers\Api\V1\BannerController;
use Modules\Grocery\Http\Controllers\Api\V1\CartController;
use Modules\Grocery\Http\Controllers\Api\V1\CheckoutController;
use Modules\Grocery\Http\Controllers\Api\V1\Driver\GroceryDriverSettingsController;
use Modules\Grocery\Http\Controllers\Api\V1\Driver\GroceryDriverTripOutcomeController;
use Modules\Grocery\Http\Controllers\Api\V1\Driver\GroceryTripController;
use Modules\Grocery\Http\Controllers\Api\V1\GroceryOrderRatingController;
use Modules\Grocery\Http\Controllers\Api\V1\GroceryStoreTagController;
use Modules\Grocery\Http\Controllers\Api\V1\HomeController;
use Modules\Grocery\Http\Controllers\Api\V1\LocationController;
use Modules\Grocery\Http\Controllers\Api\V1\OrderController;
use Modules\Grocery\Http\Controllers\Api\V1\PromoCodeController;
use Modules\Grocery\Http\Controllers\Api\V1\SearchController;
use Modules\Grocery\Http\Controllers\Api\V1\StoreController;

/*
|--------------------------------------------------------------------------
| Grocery JSON API
|--------------------------------------------------------------------------
|
| Mirrors FoodDelivery's routes/api.php shape (see that file's comment for
| why `web` middleware is used instead of bare session middleware).
| Paths under api/v1/grocery/* so VerifyCsrfToken::$except api/* applies.
*/
Route::prefix('api/v1/grocery')
    ->middleware(['web', 'grocery_addon'])
    ->group(function () {
        Route::get('/status', StatusController::class)->name('grocery.api.status');

        Route::post('/location', [LocationController::class, 'store'])->name('grocery.api.location.store');
        Route::get('/location', [LocationController::class, 'show'])->name('grocery.api.location.show');

        Route::get('/home', HomeController::class)->name('grocery.api.home');
        Route::get('/stores', [StoreController::class, 'index'])->name('grocery.api.stores.index');
        Route::get('/stores/{id}', [StoreController::class, 'show'])->name('grocery.api.stores.show');
        Route::get('/stores/{id}/catalog', [StoreController::class, 'catalog'])->name('grocery.api.stores.catalog');
        Route::get('/tags', [GroceryStoreTagController::class, 'index'])->name('grocery.api.tags.index');
        Route::get('/search', SearchController::class)->name('grocery.api.search');
        Route::get('/banners', BannerController::class)->name('grocery.api.banners');

        Route::middleware(['auth:sanctum'])->group(function () {
            Route::get('/cart', [CartController::class, 'show'])->name('grocery.api.cart.show');
            Route::post('/cart/items', [CartController::class, 'storeItem'])->name('grocery.api.cart.items.store');
            Route::patch('/cart/items/{id}', [CartController::class, 'updateItem'])->name('grocery.api.cart.items.update');
            Route::delete('/cart/items/{id}', [CartController::class, 'destroyItem'])->name('grocery.api.cart.items.destroy');
            Route::post('/cart/clear', [CartController::class, 'clear'])->name('grocery.api.cart.clear');

            Route::get('/promos', [PromoCodeController::class, 'index'])->name('grocery.api.promos.index');
            Route::post('/promos/apply', [PromoCodeController::class, 'apply'])->name('grocery.api.promos.apply');

            Route::get('/payment-gateways', [CheckoutController::class, 'paymentGateways'])->name('grocery.api.payment-gateways');
            Route::get('/checkout/quote', [CheckoutController::class, 'quote'])->name('grocery.api.checkout.quote');
            Route::post('/checkout', [CheckoutController::class, 'store'])->name('grocery.api.checkout.store');
            Route::get('/orders', [OrderController::class, 'index'])->name('grocery.api.orders.index');
            Route::get('/orders/{orderId}', [CheckoutController::class, 'showOrder'])->name('grocery.api.orders.show');
            Route::get('/orders/{orderId}/tracking', [CheckoutController::class, 'showOrderTracking'])->name('grocery.api.orders.tracking');
            Route::get('/orders/{orderId}/rating-form', [GroceryOrderRatingController::class, 'showForm'])->name('grocery.api.orders.rating-form');
            Route::post('/orders/{orderId}/rating', [GroceryOrderRatingController::class, 'store'])->name('grocery.api.orders.rating');
            Route::get('/orders/{orderId}/cancellation-policy', [CheckoutController::class, 'cancellationPolicy'])->name('grocery.api.orders.cancellation-policy');
            Route::post('/orders/{orderId}/cancellation-quote', [CheckoutController::class, 'cancellationQuote'])->name('grocery.api.orders.cancellation-quote');
            Route::get('/cancellation-reasons', [CheckoutController::class, 'cancellationReasons'])->name('grocery.api.cancellation-reasons');
            Route::post('/orders/{orderId}/cancel', [CheckoutController::class, 'cancelOrder'])->name('grocery.api.orders.cancel');
        });

        Route::middleware(['auth:sanctum'])->prefix('driver')->group(function () {
            Route::get('/settings', [GroceryDriverSettingsController::class, 'show'])->name('grocery.api.driver.settings');
            Route::post('/accept-grocery-delivery', [GroceryDriverSettingsController::class, 'toggleAcceptGroceryDelivery'])->name('grocery.api.driver.accept-grocery-delivery');
            Route::get('/trips/{requestId}', [GroceryTripController::class, 'show'])->name('grocery.api.driver.trips.show');
            Route::get('/cancellation-reasons', [GroceryDriverTripOutcomeController::class, 'reasons'])->name('grocery.api.driver.cancellation-reasons');
            Route::post('/trips/{requestId}/outcome', [GroceryDriverTripOutcomeController::class, 'store'])->name('grocery.api.driver.trips.outcome');
        });
    });
