<?php

use Illuminate\Support\Facades\Route;
use Modules\Courier\Http\Controllers\Api\V1\Customer\CourierCustomerController;
use Modules\Courier\Http\Controllers\Api\V1\Driver\CourierDriverSettingsController;
use Modules\Courier\Http\Controllers\Api\V1\Driver\CourierJobController;
use Modules\Courier\Http\Controllers\Api\V1\Driver\CourierPoolController;
use Modules\Courier\Http\Controllers\Api\V1\Driver\CourierStopController;

/*
|--------------------------------------------------------------------------
| Courier JSON API
|--------------------------------------------------------------------------
| Same shape as Pharmacy's routes/api.php: paths under api/v1/courier/* so
| VerifyCsrfToken::$except api/* applies.
*/
Route::prefix('api/v1/courier')
    ->middleware(['web', 'courier_addon', 'auth:sanctum'])
    ->group(function () {
        // Customer app
        Route::get('/config', [CourierCustomerController::class, 'config'])->name('courier.api.config');
        Route::post('/quote', [CourierCustomerController::class, 'quote'])->middleware('throttle:60,1')->name('courier.api.quote');
        Route::get('/orders', [CourierCustomerController::class, 'index'])->name('courier.api.orders.index');
        Route::get('/orders/lookup', [CourierCustomerController::class, 'lookup'])->name('courier.api.orders.lookup');
        Route::post('/orders', [CourierCustomerController::class, 'store'])->middleware('throttle:20,1')->name('courier.api.orders.store');
        Route::get('/orders/{id}', [CourierCustomerController::class, 'show'])->name('courier.api.orders.show');
        Route::post('/orders/{id}/cancel', [CourierCustomerController::class, 'cancel'])->name('courier.api.orders.cancel');
        Route::get('/payment-gateways', [CourierCustomerController::class, 'paymentGateways'])->name('courier.api.payment-gateways');
        Route::get('/cancellation-reasons', [CourierCustomerController::class, 'cancellationReasons'])->name('courier.api.cancellation-reasons');
        Route::post('/orders/{id}/cancellation-quote', [CourierCustomerController::class, 'cancellationQuote'])->name('courier.api.orders.cancellation-quote');
        Route::get('/dispute-reasons', [CourierCustomerController::class, 'disputeReasons'])->name('courier.api.dispute-reasons');
        Route::post('/orders/{id}/dispute', [CourierCustomerController::class, 'dispute'])->middleware('throttle:10,1')->name('courier.api.orders.dispute');
        Route::post('/orders/{id}/tip', [CourierCustomerController::class, 'tip'])->middleware('throttle:10,1')->name('courier.api.orders.tip');
        Route::post('/orders/{id}/rating', [CourierCustomerController::class, 'rate'])->middleware('throttle:10,1')->name('courier.api.orders.rating');
        Route::post('/orders/{id}/rating/skip', [CourierCustomerController::class, 'skipRating'])->name('courier.api.orders.rating.skip');

        Route::prefix('driver')->group(function () {
            Route::get('/settings', [CourierDriverSettingsController::class, 'show'])->name('courier.api.driver.settings');
            Route::get('/failure-reasons', [CourierDriverSettingsController::class, 'failureReasons'])->name('courier.api.driver.failure-reasons');
            Route::post('/accept-courier-delivery', [CourierDriverSettingsController::class, 'toggle'])->name('courier.api.driver.accept-courier-delivery');

            Route::get('/pool', [CourierPoolController::class, 'index'])->name('courier.api.driver.pool');
            Route::post('/pool/{id}/claim', [CourierPoolController::class, 'claim'])->name('courier.api.driver.pool.claim');
            Route::post('/pool/{id}/skip', [CourierPoolController::class, 'skip'])->name('courier.api.driver.pool.skip');

            Route::get('/jobs', [CourierJobController::class, 'index'])->name('courier.api.driver.jobs');
            Route::get('/jobs/history', [CourierJobController::class, 'history'])->name('courier.api.driver.jobs.history');
            Route::get('/jobs/{id}', [CourierJobController::class, 'show'])->name('courier.api.driver.jobs.show');
            Route::post('/jobs/{id}/release', [CourierJobController::class, 'release'])->name('courier.api.driver.jobs.release');
            Route::post('/jobs/{id}/sequence', [CourierJobController::class, 'sequence'])->name('courier.api.driver.jobs.sequence');
            Route::get('/jobs/{id}/next-stop', [CourierJobController::class, 'nextStop'])->name('courier.api.driver.jobs.next-stop');

            Route::post('/stops/{stopId}/arrive', [CourierStopController::class, 'arrive'])->name('courier.api.driver.stops.arrive');
            Route::post('/stops/{stopId}/complete', [CourierStopController::class, 'complete'])->name('courier.api.driver.stops.complete');
            Route::post('/stops/{stopId}/fail', [CourierStopController::class, 'fail'])->name('courier.api.driver.stops.fail');
        });
    });
