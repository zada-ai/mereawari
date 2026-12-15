<?php

use Illuminate\Support\Facades\Route;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\CatalogImportController as CatalogImportStoreApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\AuthController as StoreAuthApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\BranchController as StoreBranchApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\CatalogController as StoreCatalogApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\DashboardController as StoreDashboardApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\DeviceTokenController as StoreDeviceTokenApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\DocumentController as StoreDocumentApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\NotificationController as StoreNotificationApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\OfferController as StoreOfferApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\OrderController as StoreOrderApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\PayoutInfoController as StorePayoutInfoApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\PosController as StorePosApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\PrescriptionReviewController as StorePrescriptionReviewApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\ProfileController as StoreProfileApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\PromoCodeController as StorePromoCodeApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\RefundController as StoreRefundApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\ReportsController as StoreReportsApiController;
use Modules\Pharmacy\Http\Controllers\Api\V1\Store\TeamController as StoreTeamApiController;

/*
|--------------------------------------------------------------------------
| Pharmacy Store (merchant) mobile API
|--------------------------------------------------------------------------
|
| Mirrors FoodDelivery's routes/store-api.php shape, under its own
| /api/v1/pharmacy/store/* prefix (separate vendor login per the confirmed
| "fully separate vendor category" architecture decision — a merchant
| selling both medicines and food logs into each store app separately).
*/
Route::prefix('api/v1/pharmacy/store')
    ->middleware(['api', 'pharmacy_addon'])
    ->group(function () {
        Route::post('/login', [StoreAuthApiController::class, 'login'])->name('pharmacy.api.store.login');
        Route::post('/forgot-password', [StoreAuthApiController::class, 'forgotPassword'])->name('pharmacy.api.store.forgot-password');

        Route::middleware(['auth:sanctum'])->group(function () {
            Route::post('/logout', [StoreAuthApiController::class, 'logout'])->name('pharmacy.api.store.logout');
            Route::get('/me', [StoreAuthApiController::class, 'me'])->name('pharmacy.api.store.me');

            Route::post('/device-token', [StoreDeviceTokenApiController::class, 'update'])->name('pharmacy.api.store.device-token.update');
            Route::get('/firebase/token', [StoreNotificationApiController::class, 'firebaseToken'])->name('pharmacy.api.store.firebase.token');

            Route::get('/dashboard/stats', [StoreDashboardApiController::class, 'stats'])->name('pharmacy.api.store.dashboard.stats');
            Route::post('/dashboard/toggle-open', [StoreDashboardApiController::class, 'toggleOpen'])->name('pharmacy.api.store.dashboard.toggle-open');

            Route::get('/catalog/import/template', [CatalogImportStoreApiController::class, 'template'])->name('pharmacy.api.store.catalog.import.template');
            Route::get('/catalog/import/export', [CatalogImportStoreApiController::class, 'export'])->name('pharmacy.api.store.catalog.import.export');
            Route::get('/catalog/import/batches', [CatalogImportStoreApiController::class, 'history'])->name('pharmacy.api.store.catalog.import.batches');
            Route::post('/catalog/import', [CatalogImportStoreApiController::class, 'start'])->middleware('throttle:20,1')->name('pharmacy.api.store.catalog.import.run');
            Route::get('/catalog/import/batches/{id}', [CatalogImportStoreApiController::class, 'show'])->name('pharmacy.api.store.catalog.import.show');
            Route::post('/catalog/import/batches/{id}/confirm', [CatalogImportStoreApiController::class, 'confirm'])->middleware('throttle:20,1')->name('pharmacy.api.store.catalog.import.confirm');
            Route::get('/catalog/import/batches/{id}/report', [CatalogImportStoreApiController::class, 'report'])->name('pharmacy.api.store.catalog.import.report');
            Route::get('/catalog', [StoreCatalogApiController::class, 'index'])->name('pharmacy.api.store.catalog.index');
            Route::post('/catalog/categories', [StoreCatalogApiController::class, 'storeCategory'])->name('pharmacy.api.store.catalog.categories.store');
            Route::put('/catalog/categories/{id}', [StoreCatalogApiController::class, 'updateCategory'])->name('pharmacy.api.store.catalog.categories.update');
            Route::delete('/catalog/categories/{id}', [StoreCatalogApiController::class, 'destroyCategory'])->name('pharmacy.api.store.catalog.categories.destroy');
            Route::post('/catalog/products', [StoreCatalogApiController::class, 'storeProduct'])->name('pharmacy.api.store.catalog.products.store');
            Route::put('/catalog/products/{id}', [StoreCatalogApiController::class, 'updateProduct'])->name('pharmacy.api.store.catalog.products.update');
            Route::delete('/catalog/products/{id}', [StoreCatalogApiController::class, 'destroyProduct'])->name('pharmacy.api.store.catalog.products.destroy');
            Route::post('/catalog/products/toggle', [StoreCatalogApiController::class, 'toggleProduct'])->name('pharmacy.api.store.catalog.products.toggle');
            Route::post('/catalog/products/stock', [StoreCatalogApiController::class, 'updateStock'])->name('pharmacy.api.store.catalog.products.stock');

            Route::get('/promo-codes', [StorePromoCodeApiController::class, 'index'])->name('pharmacy.api.store.promo-codes.index');
            Route::post('/promo-codes', [StorePromoCodeApiController::class, 'store'])->name('pharmacy.api.store.promo-codes.store');
            Route::get('/promo-codes/{id}', [StorePromoCodeApiController::class, 'show'])->name('pharmacy.api.store.promo-codes.show');
            Route::put('/promo-codes/{id}', [StorePromoCodeApiController::class, 'update'])->name('pharmacy.api.store.promo-codes.update');
            Route::delete('/promo-codes/{id}', [StorePromoCodeApiController::class, 'destroy'])->name('pharmacy.api.store.promo-codes.destroy');
            Route::get('/promo-codes/{id}/usages', [StorePromoCodeApiController::class, 'usages'])->name('pharmacy.api.store.promo-codes.usages');

            Route::get('/offers', [StoreOfferApiController::class, 'index'])->name('pharmacy.api.store.offers.index');
            Route::post('/offers', [StoreOfferApiController::class, 'store'])->name('pharmacy.api.store.offers.store');
            Route::put('/offers/{id}', [StoreOfferApiController::class, 'update'])->name('pharmacy.api.store.offers.update');
            Route::delete('/offers/{id}', [StoreOfferApiController::class, 'destroy'])->name('pharmacy.api.store.offers.destroy');

            Route::get('/profile', [StoreProfileApiController::class, 'show'])->name('pharmacy.api.store.profile.show');
            Route::put('/profile', [StoreProfileApiController::class, 'update'])->name('pharmacy.api.store.profile.update');

            Route::get('/payout-info', [StorePayoutInfoApiController::class, 'show'])->name('pharmacy.api.store.payout-info.show');
            Route::post('/payout-info', [StorePayoutInfoApiController::class, 'update'])->name('pharmacy.api.store.payout-info.update');

            Route::get('/refunds', [StoreRefundApiController::class, 'index'])->name('pharmacy.api.store.refunds.index');

            Route::get('/prescriptions', [StorePrescriptionReviewApiController::class, 'index'])->name('pharmacy.api.store.prescriptions.index');
            Route::get('/prescriptions/{id}', [StorePrescriptionReviewApiController::class, 'show'])->name('pharmacy.api.store.prescriptions.show');
            Route::post('/prescriptions/{id}/review', [StorePrescriptionReviewApiController::class, 'review'])->name('pharmacy.api.store.prescriptions.review');

            Route::get('/reports/stats', [StoreReportsApiController::class, 'stats'])->name('pharmacy.api.store.reports.stats');
            Route::get('/reports/payout-history', [StoreReportsApiController::class, 'payoutHistory'])->name('pharmacy.api.store.reports.payout-history');
            Route::get('/reports/earnings-breakdown', [StoreReportsApiController::class, 'earningsBreakdown'])->name('pharmacy.api.store.reports.earnings-breakdown');

            Route::get('/pos/catalog', [StorePosApiController::class, 'catalog'])->name('pharmacy.api.store.pos.catalog');
            Route::post('/pos/quote', [StorePosApiController::class, 'quote'])->name('pharmacy.api.store.pos.quote');
            Route::post('/pos/orders', [StorePosApiController::class, 'storeOrder'])->name('pharmacy.api.store.pos.orders.store');
            Route::get('/pos/orders/{orderId}/receipt', [StorePosApiController::class, 'receipt'])->name('pharmacy.api.store.pos.orders.receipt');

            Route::get('/branches', [StoreBranchApiController::class, 'index'])->name('pharmacy.api.store.branches.index');
            Route::post('/branches/switch', [StoreBranchApiController::class, 'switchBranch'])->name('pharmacy.api.store.branches.switch');

            Route::get('/documents/owner', [StoreDocumentApiController::class, 'ownerIndex'])->name('pharmacy.api.store.documents.owner.index');
            Route::post('/documents/owner/{documentId}', [StoreDocumentApiController::class, 'ownerUpload'])->name('pharmacy.api.store.documents.owner.upload');
            Route::get('/documents/branch', [StoreDocumentApiController::class, 'branchIndex'])->name('pharmacy.api.store.documents.branch.index');
            Route::post('/documents/branch/{documentId}', [StoreDocumentApiController::class, 'branchUpload'])->name('pharmacy.api.store.documents.branch.upload');

            Route::get('/team', [StoreTeamApiController::class, 'index'])->name('pharmacy.api.store.team.index');
            Route::post('/team', [StoreTeamApiController::class, 'store'])->name('pharmacy.api.store.team.store');
            Route::put('/team/{id}', [StoreTeamApiController::class, 'update'])->name('pharmacy.api.store.team.update');
            Route::post('/team/{id}/deactivate', [StoreTeamApiController::class, 'deactivate'])->name('pharmacy.api.store.team.deactivate');

            Route::get('/orders', [StoreOrderApiController::class, 'index'])->name('pharmacy.api.store.orders.index');
            Route::get('/orders/export', [StoreOrderApiController::class, 'export'])->name('pharmacy.api.store.orders.export');
            Route::post('/orders/process-expired', [StoreOrderApiController::class, 'processExpired'])->name('pharmacy.api.store.orders.process-expired');
            Route::get('/orders/{orderId}', [StoreOrderApiController::class, 'show'])->name('pharmacy.api.store.orders.show');
            Route::post('/orders/{orderId}/accept', [StoreOrderApiController::class, 'accept'])->name('pharmacy.api.store.orders.accept');
            Route::post('/orders/{orderId}/reject', [StoreOrderApiController::class, 'reject'])->name('pharmacy.api.store.orders.reject');
            Route::post('/orders/{orderId}/dispensing', [StoreOrderApiController::class, 'dispensing'])->name('pharmacy.api.store.orders.dispensing');
            Route::post('/orders/{orderId}/ready', [StoreOrderApiController::class, 'ready'])->name('pharmacy.api.store.orders.ready');
            Route::post('/orders/{orderId}/complete', [StoreOrderApiController::class, 'complete'])->name('pharmacy.api.store.orders.complete');
        });
    });
