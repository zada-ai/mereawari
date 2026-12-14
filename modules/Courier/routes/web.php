<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\LandingTranslateController;
use Modules\Courier\Http\Controllers\Web\CourierPublicPriceController;
use Modules\Courier\Http\Controllers\Web\CourierTrackingController;
use Modules\Courier\Http\Controllers\Admin\CourierCancellationReasonController;
use Modules\Courier\Http\Controllers\Admin\CourierCategoryController;
use Modules\Courier\Http\Controllers\Admin\CourierDashboardController;
use Modules\Courier\Http\Controllers\Admin\CourierDisputeController;
use Modules\Courier\Http\Controllers\Admin\CourierFailureReviewController;
use Modules\Courier\Http\Controllers\Admin\CourierOrderController;
use Modules\Courier\Http\Controllers\Admin\CourierPromoController;
use Modules\Courier\Http\Controllers\Admin\CourierRatingController;
use Modules\Courier\Http\Controllers\Admin\CourierReportsController;
use Modules\Courier\Http\Controllers\Admin\CourierPricingController;
use Modules\Courier\Http\Controllers\Admin\CourierSettingsController;

Route::prefix('courier')
    ->middleware(['web', 'auth:sanctum', config('jetstream.auth_session'), 'courier_admin'])
    ->group(function () {
        // Settings stay reachable when the addon is off so admins can re-enable it.
        Route::prefix('admin')->middleware('permission:courier-settings')->group(function () {
            Route::get('/settings', [CourierSettingsController::class, 'index'])->name('courier.admin.settings');
            Route::post('/settings', [CourierSettingsController::class, 'update'])->name('courier.admin.settings.update');
        });
    });

/*
|--------------------------------------------------------------------------
| Public tracking (no login): the status timeline of one job
|--------------------------------------------------------------------------
*/
Route::middleware('web')->group(function () {
    // The landing site's price calculator.
    Route::get('/price', [CourierPublicPriceController::class, 'show'])->name('courier.price.show');
    Route::get('/price/places', [CourierPublicPriceController::class, 'places'])->middleware('throttle:40,1')->name('courier.price.places');
    Route::post('/price/estimate', [CourierPublicPriceController::class, 'estimate'])->middleware('throttle:20,1')->name('courier.price.estimate');

    Route::get('/track', [CourierTrackingController::class, 'form'])->name('courier.track.form');
    Route::post('/track/lookup', [CourierTrackingController::class, 'lookup'])->middleware('throttle:8,1')->name('courier.track.lookup');
    Route::get('/track/{token}/data', [CourierTrackingController::class, 'data'])->middleware('throttle:60,1')->name('courier.track.data');
    Route::get('/track/{token}', [CourierTrackingController::class, 'show'])->middleware('throttle:60,1')->name('courier.track.show');
});

/*
|--------------------------------------------------------------------------
| Order screens: shared by the admin panel and Dispatcher Pro
|--------------------------------------------------------------------------
| The same controller actions serve both portals; the page picks its layout and builds its URLs
| from the portal props the controller sends. Pricing, sizes, settings and the dashboard stay
| admin-only.
*/
$orderRoutes = function (string $namePrefix) {
    Route::prefix('orders')->group(function () use ($namePrefix) {
        Route::get('/', [CourierOrderController::class, 'index'])->name("$namePrefix.orders.index");
        Route::get('/list', [CourierOrderController::class, 'list'])->name("$namePrefix.orders.list");
        Route::get('/create', [CourierOrderController::class, 'create'])->name("$namePrefix.orders.create");
        Route::post('/quote', [CourierOrderController::class, 'quote'])->name("$namePrefix.orders.quote");
        Route::post('/', [CourierOrderController::class, 'store'])->name("$namePrefix.orders.store");
        Route::get('/eligible-drivers', [CourierOrderController::class, 'eligibleDrivers'])->name("$namePrefix.orders.eligible-drivers");
        Route::get('/geocode', [CourierOrderController::class, 'geocode'])->name("$namePrefix.orders.geocode");
        Route::get('/customers', [CourierOrderController::class, 'customers'])->name("$namePrefix.orders.customers");
        Route::get('/view/{id}', [CourierOrderController::class, 'show'])->name("$namePrefix.orders.view");
        Route::post('/{id}/assign-driver', [CourierOrderController::class, 'assignDriver'])->name("$namePrefix.orders.assign-driver");
        Route::post('/{id}/unassign-driver', [CourierOrderController::class, 'unassignDriver'])->name("$namePrefix.orders.unassign-driver");
        Route::post('/{id}/cancel', [CourierOrderController::class, 'cancel'])->name("$namePrefix.orders.cancel");
    });
};

Route::prefix('courier')
    ->middleware(['web', 'auth:sanctum', config('jetstream.auth_session'), 'courier_addon', 'courier_admin'])
    ->group(function () use ($orderRoutes) {
        Route::prefix('admin')->group(function () use ($orderRoutes) {
            Route::middleware('permission:courier-dashboard')->group(function () {
                Route::get('/dashboard', [CourierDashboardController::class, 'index'])->name('courier.admin.dashboard');
                Route::get('/dashboard/stats', [CourierDashboardController::class, 'stats'])->name('courier.admin.dashboard.stats');
            });

            // Jobs, new job, invoices and the money actions on a job: one page's worth, one permission.
            Route::middleware('permission:courier-orders')->group(function () use ($orderRoutes) {
            $orderRoutes('courier.admin');

            // Printable invoices carry the platform's and the driver's money, so they are admin only too.
            Route::get('/orders/{id}/invoice', [CourierOrderController::class, 'invoice'])->name('courier.admin.orders.invoice');

            // Money actions on goods-cash payouts: admin only, deliberately not shared with Dispatcher Pro.
            Route::post('/orders/{id}/start-return', [CourierOrderController::class, 'startReturn'])->name('courier.admin.orders.return.start');
            Route::post('/orders/{id}/return-fee/waive', [CourierOrderController::class, 'waiveReturnFee'])->name('courier.admin.orders.return.waive');
            Route::post('/orders/{id}/return-fee/collect', [CourierOrderController::class, 'collectReturnFee'])->name('courier.admin.orders.return.collect');
            Route::post('/orders/{id}/cod-payout/withhold', [CourierOrderController::class, 'withholdPayout'])->name('courier.admin.orders.payout.withhold');
            Route::post('/orders/{id}/cod-payout/resume', [CourierOrderController::class, 'resumePayout'])->name('courier.admin.orders.payout.resume');
            Route::post('/orders/{id}/partial-refund/mark-paid', [CourierOrderController::class, 'markRefundPaid'])->name('courier.admin.orders.refund.mark-paid');
            Route::post('/orders/{id}/cod-payout/mark-paid', [CourierOrderController::class, 'markPayoutPaid'])->name('courier.admin.orders.payout.mark-paid');
            });

            // Admin-only review of jobs the driver reached but was not paid a call-out fee for.
            Route::middleware('permission:courier-failures')->group(function () {
                Route::get('/failures', [CourierFailureReviewController::class, 'index'])->name('courier.admin.failures.index');
                Route::get('/failures/list', [CourierFailureReviewController::class, 'list'])->name('courier.admin.failures.list');
                Route::post('/failures/{id}/approve', [CourierFailureReviewController::class, 'approve'])->name('courier.admin.failures.approve');
                Route::post('/failures/{id}/dismiss', [CourierFailureReviewController::class, 'dismiss'])->name('courier.admin.failures.dismiss');
            });

            // Customer cancellation reasons, and the reasons a driver gives when a stop fails (same page, other actor).
            foreach (['cancellation-reasons', 'failure-reasons'] as $reasons) {
                Route::prefix($reasons)->middleware('permission:courier-reasons')->group(function () use ($reasons) {
                    Route::get('/', [CourierCancellationReasonController::class, 'index'])->name("courier.admin.$reasons.index");
                    Route::post('/', [CourierCancellationReasonController::class, 'store'])->name("courier.admin.$reasons.store");
                    // The same AI "translate from default language" helper the landing CMS uses.
                    Route::post('/translate', [LandingTranslateController::class, 'translate'])->name("courier.admin.$reasons.translate");
                    Route::post('/{id}', [CourierCancellationReasonController::class, 'update'])->name("courier.admin.$reasons.update");
                    Route::delete('/{id}', [CourierCancellationReasonController::class, 'destroy'])->name("courier.admin.$reasons.destroy");
                });
            }

            Route::prefix('promos')->middleware('permission:courier-promos')->group(function () {
                Route::get('/', [CourierPromoController::class, 'index'])->name('courier.admin.promos.index');
                Route::post('/', [CourierPromoController::class, 'store'])->name('courier.admin.promos.store');
                Route::post('/{id}', [CourierPromoController::class, 'update'])->name('courier.admin.promos.update');
                Route::delete('/{id}', [CourierPromoController::class, 'destroy'])->name('courier.admin.promos.destroy');
            });

            Route::prefix('reports')->middleware('permission:courier-reports')->group(function () {
                Route::get('/', [CourierReportsController::class, 'index'])->name('courier.admin.reports.index');
                Route::get('/data', [CourierReportsController::class, 'data'])->name('courier.admin.reports.data');
                Route::post('/export', [CourierReportsController::class, 'export'])->name('courier.admin.reports.export');
            });

            Route::prefix('disputes')->middleware('permission:courier-disputes')->group(function () {
                Route::get('/', [CourierDisputeController::class, 'index'])->name('courier.admin.disputes.index');
                Route::post('/{id}/approve', [CourierDisputeController::class, 'approve'])->name('courier.admin.disputes.approve');
                Route::post('/{id}/reject', [CourierDisputeController::class, 'reject'])->name('courier.admin.disputes.reject');
            });

            Route::get('/ratings', [CourierRatingController::class, 'index'])->middleware('permission:courier-ratings')->name('courier.admin.ratings.index');

            Route::prefix('categories')->middleware('permission:courier-categories')->group(function () {
                Route::get('/', [CourierCategoryController::class, 'index'])->name('courier.admin.categories.index');
                Route::post('/', [CourierCategoryController::class, 'store'])->name('courier.admin.categories.store');
                // Same AI "translate from default language" helper the landing CMS uses.
                Route::post('/translate', [LandingTranslateController::class, 'translate'])->name('courier.admin.categories.translate');
                Route::post('/{id}', [CourierCategoryController::class, 'update'])->name('courier.admin.categories.update');
                Route::delete('/{id}', [CourierCategoryController::class, 'destroy'])->name('courier.admin.categories.destroy');
            });

            Route::prefix('pricing')->middleware('permission:courier-pricing')->group(function () {
                Route::get('/', [CourierPricingController::class, 'index'])->name('courier.admin.pricing.index');
                Route::post('/rules', [CourierPricingController::class, 'storeRule'])->name('courier.admin.pricing.rules.store');
                Route::post('/rules/{id}', [CourierPricingController::class, 'updateRule'])->name('courier.admin.pricing.rules.update');
                Route::delete('/rules/{id}', [CourierPricingController::class, 'destroyRule'])->name('courier.admin.pricing.rules.destroy');
                Route::post('/tiers', [CourierPricingController::class, 'storeTier'])->name('courier.admin.pricing.tiers.store');
                Route::post('/tiers/{id}', [CourierPricingController::class, 'updateTier'])->name('courier.admin.pricing.tiers.update');
                Route::delete('/tiers/{id}', [CourierPricingController::class, 'destroyTier'])->name('courier.admin.pricing.tiers.destroy');
            });
        });
    });

// Dispatcher Pro: gated by its own permission, not by admin dashboard access.
Route::prefix('dispatcher-pro/courier')
    ->middleware(['web', 'auth:sanctum', config('jetstream.auth_session'), 'courier_addon', 'permission:dispatcher-courier'])
    ->group(function () use ($orderRoutes) {
        $orderRoutes('courier.pro');
    });
