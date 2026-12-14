<?php

use Illuminate\Support\Facades\Route;
use Modules\Pharmacy\Http\Controllers\Api\StatusController;
use Modules\Pharmacy\Http\Controllers\Api\V1\BannerController;
use Modules\Pharmacy\Http\Controllers\Api\V1\CartController;
use Modules\Pharmacy\Http\Controllers\Api\V1\CheckoutController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Driver\PharmacyDriverSettingsController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Driver\PharmacyDriverTripOutcomeController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Driver\PharmacyTripController;
use Modules\Pharmacy\Http\Controllers\Api\V1\PharmacyOrderRatingController;
use Modules\Pharmacy\Http\Controllers\Api\V1\PharmacyStoreTagController;
use Modules\Pharmacy\Http\Controllers\Api\V1\PrescriptionController;
use Modules\Pharmacy\Http\Controllers\Api\V1\HomeController;
use Modules\Pharmacy\Http\Controllers\Api\V1\LocationController;
use Modules\Pharmacy\Http\Controllers\Api\V1\OrderController;
use Modules\Pharmacy\Http\Controllers\Api\V1\PromoCodeController;
use Modules\Pharmacy\Http\Controllers\Api\V1\SearchController;
use Modules\Pharmacy\Http\Controllers\Api\V1\StoreController;

/*
|--------------------------------------------------------------------------
| Pharmacy JSON API
|--------------------------------------------------------------------------
|
| Mirrors FoodDelivery's routes/api.php shape (see that file's comment for
| why `web` middleware is used instead of bare session middleware).
| Paths under api/v1/pharmacy/* so VerifyCsrfToken::$except api/* applies.
*/
Route::prefix('api/v1/pharmacy')
    ->middleware(['web', 'pharmacy_addon'])
    ->group(function () {
        Route::get('/status', StatusController::class)->name('pharmacy.api.status');

        Route::post('/location', [LocationController::class, 'store'])->name('pharmacy.api.location.store');
        Route::get('/location', [LocationController::class, 'show'])->name('pharmacy.api.location.show');

        Route::get('/home', HomeController::class)->name('pharmacy.api.home');
        Route::get('/stores', [StoreController::class, 'index'])->name('pharmacy.api.stores.index');
        Route::get('/stores/{id}', [StoreController::class, 'show'])->name('pharmacy.api.stores.show');
        Route::get('/stores/{id}/catalog', [StoreController::class, 'catalog'])->name('pharmacy.api.stores.catalog');
        Route::get('/tags', [PharmacyStoreTagController::class, 'index'])->name('pharmacy.api.tags.index');
        Route::get('/search', SearchController::class)->name('pharmacy.api.search');
        Route::get('/banners', BannerController::class)->name('pharmacy.api.banners');

        Route::middleware(['auth:sanctum'])->group(function () {
            Route::get('/cart', [CartController::class, 'show'])->name('pharmacy.api.cart.show');
            Route::post('/cart/items', [CartController::class, 'storeItem'])->name('pharmacy.api.cart.items.store');
            Route::patch('/cart/items/{id}', [CartController::class, 'updateItem'])->name('pharmacy.api.cart.items.update');
            Route::delete('/cart/items/{id}', [CartController::class, 'destroyItem'])->name('pharmacy.api.cart.items.destroy');
            Route::post('/cart/clear', [CartController::class, 'clear'])->name('pharmacy.api.cart.clear');

            Route::get('/prescriptions/pending', [PrescriptionController::class, 'pending'])->name('pharmacy.api.prescriptions.pending');
            Route::post('/prescriptions', [PrescriptionController::class, 'store'])->name('pharmacy.api.prescriptions.store');

            Route::get('/promos', [PromoCodeController::class, 'index'])->name('pharmacy.api.promos.index');
            Route::post('/promos/apply', [PromoCodeController::class, 'apply'])->name('pharmacy.api.promos.apply');

            Route::get('/payment-gateways', [CheckoutController::class, 'paymentGateways'])->name('pharmacy.api.payment-gateways');
            Route::get('/checkout/quote', [CheckoutController::class, 'quote'])->name('pharmacy.api.checkout.quote');
            Route::post('/checkout', [CheckoutController::class, 'store'])->name('pharmacy.api.checkout.store');
            Route::get('/orders', [OrderController::class, 'index'])->name('pharmacy.api.orders.index');
            Route::get('/orders/{orderId}', [CheckoutController::class, 'showOrder'])->name('pharmacy.api.orders.show');
            Route::get('/orders/{orderId}/tracking', [CheckoutController::class, 'showOrderTracking'])->name('pharmacy.api.orders.tracking');
            Route::get('/orders/{orderId}/rating-form', [PharmacyOrderRatingController::class, 'showForm'])->name('pharmacy.api.orders.rating-form');
            Route::post('/orders/{orderId}/rating', [PharmacyOrderRatingController::class, 'store'])->name('pharmacy.api.orders.rating');
            Route::get('/orders/{orderId}/cancellation-policy', [CheckoutController::class, 'cancellationPolicy'])->name('pharmacy.api.orders.cancellation-policy');
            Route::post('/orders/{orderId}/cancellation-quote', [CheckoutController::class, 'cancellationQuote'])->name('pharmacy.api.orders.cancellation-quote');
            Route::get('/cancellation-reasons', [CheckoutController::class, 'cancellationReasons'])->name('pharmacy.api.cancellation-reasons');
            Route::post('/orders/{orderId}/cancel', [CheckoutController::class, 'cancelOrder'])->name('pharmacy.api.orders.cancel');
        });

        Route::middleware(['auth:sanctum'])->prefix('driver')->group(function () {
            Route::get('/settings', [PharmacyDriverSettingsController::class, 'show'])->name('pharmacy.api.driver.settings');
            Route::post('/accept-pharmacy-delivery', [PharmacyDriverSettingsController::class, 'toggleAcceptPharmacyDelivery'])->name('pharmacy.api.driver.accept-pharmacy-delivery');
            Route::get('/trips/{requestId}', [PharmacyTripController::class, 'show'])->name('pharmacy.api.driver.trips.show');
            Route::get('/cancellation-reasons', [PharmacyDriverTripOutcomeController::class, 'reasons'])->name('pharmacy.api.driver.cancellation-reasons');
            Route::post('/trips/{requestId}/outcome', [PharmacyDriverTripOutcomeController::class, 'store'])->name('pharmacy.api.driver.trips.outcome');
        });
    });
