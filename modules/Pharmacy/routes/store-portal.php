<?php

use Illuminate\Support\Facades\Route;
use Modules\Pharmacy\Http\Controllers\Store\AuthController;
use Modules\Pharmacy\Http\Controllers\Store\BranchController;
use Modules\Pharmacy\Http\Controllers\Store\BranchDocumentController;
use Modules\Pharmacy\Http\Controllers\Store\CatalogCategoryController;
use Modules\Pharmacy\Http\Controllers\Store\CatalogController;
use Modules\Pharmacy\Http\Controllers\Store\CatalogImportController;
use Modules\Pharmacy\Http\Controllers\Store\CatalogProductController;
use Modules\Pharmacy\Http\Controllers\Store\DashboardController;
use Modules\Pharmacy\Http\Controllers\Store\DocumentHubController;
use Modules\Pharmacy\Http\Controllers\Store\NotificationController;
use Modules\Pharmacy\Http\Controllers\Store\OfferController;
use Modules\Pharmacy\Http\Controllers\Store\OrderController;
use Modules\Pharmacy\Http\Controllers\Store\OwnerDocumentController;
use Modules\Pharmacy\Http\Controllers\Store\PayoutController;
use Modules\Pharmacy\Http\Controllers\Store\PosController;
use Modules\Pharmacy\Http\Controllers\Store\PrescriptionReviewController;
use Modules\Pharmacy\Http\Controllers\Store\PromoCodeController;
use Modules\Pharmacy\Http\Controllers\Store\ProfileController;
use Modules\Pharmacy\Http\Controllers\Store\RefundController;
use Modules\Pharmacy\Http\Controllers\Store\ReportsController;
use Modules\Pharmacy\Http\Controllers\Store\TeamController;

/*
|--------------------------------------------------------------------------
| Pharmacy store portal (Phase 6: POS)
|--------------------------------------------------------------------------
|
| Login itself lives at the shared /store/login (routes/web/store-portal.php,
| App\Http\Controllers\StorePortal\AuthController) — this file only owns
| Pharmacy's own portal pages once a session already exists. Mirrors
| modules/FoodDelivery/routes/store-portal.php's shape; grows one phase at a
| time — see the store-portal build plan.
*/
Route::prefix('pharmacy-delivery/store')
    ->middleware(['web', 'pharmacy_addon'])
    ->group(function () {
        Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'pharmacy_store_portal'])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout'])->name('pharmacy-delivery.store.logout');

            Route::get('/dashboard', [DashboardController::class, 'index'])->name('pharmacy-delivery.store.dashboard');
            Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->name('pharmacy-delivery.store.dashboard.stats');
            Route::post('/dashboard/toggle-open', [DashboardController::class, 'toggleOpen'])->name('pharmacy-delivery.store.dashboard.toggle-open');

            Route::get('/branches', [BranchController::class, 'index'])->name('pharmacy-delivery.store.branches');
            Route::post('/branches/switch', [BranchController::class, 'switchBranch'])->name('pharmacy-delivery.store.branches.switch');

            Route::get('/orders', [OrderController::class, 'index'])->name('pharmacy-delivery.store.orders.index');
            Route::get('/orders/list', [OrderController::class, 'list'])->name('pharmacy-delivery.store.orders.list');
            Route::get('/orders/export', [OrderController::class, 'export'])->name('pharmacy-delivery.store.orders.export');
            Route::post('/orders/process-expired', [OrderController::class, 'processExpired'])->name('pharmacy-delivery.store.orders.process-expired');
            Route::get('/orders/{orderId}', [OrderController::class, 'show'])->name('pharmacy-delivery.store.orders.show');
            Route::post('/orders/{orderId}/accept', [OrderController::class, 'accept'])->name('pharmacy-delivery.store.orders.accept');
            Route::post('/orders/{orderId}/reject', [OrderController::class, 'reject'])->name('pharmacy-delivery.store.orders.reject');
            Route::post('/orders/{orderId}/dispensing', [OrderController::class, 'dispensing'])->name('pharmacy-delivery.store.orders.dispensing');
            Route::post('/orders/{orderId}/ready', [OrderController::class, 'ready'])->name('pharmacy-delivery.store.orders.ready');
            Route::post('/orders/{orderId}/complete', [OrderController::class, 'complete'])->name('pharmacy-delivery.store.orders.complete');

            Route::post('/notifications/clear', [NotificationController::class, 'clearAll'])->name('pharmacy-delivery.store.notifications.clear');
            Route::delete('/notifications/{notificationId}', [NotificationController::class, 'destroy'])->name('pharmacy-delivery.store.notifications.destroy');
            Route::get('/firebase/token', [NotificationController::class, 'firebaseToken'])->name('pharmacy-delivery.store.firebase.token');

            Route::get('/catalog', [CatalogController::class, 'index'])->name('pharmacy-delivery.store.catalog.index');
            Route::get('/catalog/list', [CatalogController::class, 'list'])->name('pharmacy-delivery.store.catalog.list');

            Route::prefix('catalog/import')->group(function () {
                Route::get('/', [CatalogImportController::class, 'page'])->name('pharmacy-delivery.store.catalog.import');
                Route::get('/template', [CatalogImportController::class, 'template'])->name('pharmacy-delivery.store.catalog.import.template');
                Route::get('/export', [CatalogImportController::class, 'export'])->name('pharmacy-delivery.store.catalog.import.export');
                Route::get('/batches', [CatalogImportController::class, 'history'])->name('pharmacy-delivery.store.catalog.import.batches');
                Route::post('/', [CatalogImportController::class, 'start'])->middleware('throttle:20,1')->name('pharmacy-delivery.store.catalog.import.run');
                Route::get('/batches/{id}', [CatalogImportController::class, 'show'])->name('pharmacy-delivery.store.catalog.import.batches.show');
                Route::post('/batches/{id}/confirm', [CatalogImportController::class, 'confirm'])->middleware('throttle:20,1')->name('pharmacy-delivery.store.catalog.import.batches.confirm');
                Route::get('/batches/{id}/report', [CatalogImportController::class, 'report'])->name('pharmacy-delivery.store.catalog.import.batches.report');
            });

            Route::prefix('catalog/categories')->group(function () {
                Route::get('/create', [CatalogCategoryController::class, 'create'])->name('pharmacy-delivery.store.catalog.categories.create');
                Route::post('/store', [CatalogCategoryController::class, 'store'])->name('pharmacy-delivery.store.catalog.categories.store');
                Route::get('/edit/{id}', [CatalogCategoryController::class, 'edit'])->name('pharmacy-delivery.store.catalog.categories.edit');
                Route::post('/update/{id}', [CatalogCategoryController::class, 'update'])->name('pharmacy-delivery.store.catalog.categories.update');
                Route::delete('/delete/{id}', [CatalogCategoryController::class, 'destroy'])->name('pharmacy-delivery.store.catalog.categories.delete');
                Route::post('/update-status', [CatalogCategoryController::class, 'updateStatus'])->name('pharmacy-delivery.store.catalog.categories.updateStatus');
            });

            Route::prefix('catalog/products')->group(function () {
                Route::get('/create', [CatalogProductController::class, 'create'])->name('pharmacy-delivery.store.catalog.products.create');
                Route::post('/store', [CatalogProductController::class, 'store'])->name('pharmacy-delivery.store.catalog.products.store');
                Route::get('/edit/{id}', [CatalogProductController::class, 'edit'])->name('pharmacy-delivery.store.catalog.products.edit');
                Route::post('/update/{id}', [CatalogProductController::class, 'update'])->name('pharmacy-delivery.store.catalog.products.update');
                Route::delete('/delete/{id}', [CatalogProductController::class, 'destroy'])->name('pharmacy-delivery.store.catalog.products.delete');
                Route::post('/update-status', [CatalogProductController::class, 'updateStatus'])->name('pharmacy-delivery.store.catalog.products.updateStatus');
            });

            Route::prefix('promo-codes')->group(function () {
                Route::get('/', [PromoCodeController::class, 'index'])->name('pharmacy-delivery.store.promo-codes.index');
                Route::get('/list', [PromoCodeController::class, 'list'])->name('pharmacy-delivery.store.promo-codes.list');
                Route::get('/create', [PromoCodeController::class, 'create'])->name('pharmacy-delivery.store.promo-codes.create');
                Route::post('/store', [PromoCodeController::class, 'store'])->name('pharmacy-delivery.store.promo-codes.store');
                Route::get('/edit/{id}', [PromoCodeController::class, 'edit'])->name('pharmacy-delivery.store.promo-codes.edit');
                Route::post('/update/{id}', [PromoCodeController::class, 'update'])->name('pharmacy-delivery.store.promo-codes.update');
                Route::delete('/delete/{id}', [PromoCodeController::class, 'destroy'])->name('pharmacy-delivery.store.promo-codes.delete');
                Route::post('/update-status', [PromoCodeController::class, 'updateStatus'])->name('pharmacy-delivery.store.promo-codes.updateStatus');
                Route::get('/store-catalog', [PromoCodeController::class, 'storeCatalog'])->name('pharmacy-delivery.store.promo-codes.storeCatalog');
                Route::get('/{id}/usages', [PromoCodeController::class, 'usages'])->name('pharmacy-delivery.store.promo-codes.usages');
            });

            Route::prefix('offers')->group(function () {
                Route::get('/', [OfferController::class, 'index'])->name('pharmacy-delivery.store.offers.index');
                Route::get('/list', [OfferController::class, 'list'])->name('pharmacy-delivery.store.offers.list');
                Route::get('/create', [OfferController::class, 'create'])->name('pharmacy-delivery.store.offers.create');
                Route::post('/store', [OfferController::class, 'store'])->name('pharmacy-delivery.store.offers.store');
                Route::get('/edit/{id}', [OfferController::class, 'edit'])->name('pharmacy-delivery.store.offers.edit');
                Route::post('/update/{id}', [OfferController::class, 'update'])->name('pharmacy-delivery.store.offers.update');
                Route::delete('/delete/{id}', [OfferController::class, 'destroy'])->name('pharmacy-delivery.store.offers.delete');
                Route::post('/update-status', [OfferController::class, 'updateStatus'])->name('pharmacy-delivery.store.offers.updateStatus');
            });

            Route::get('/profile', [ProfileController::class, 'edit'])->name('pharmacy-delivery.store.profile');
            Route::post('/profile', [ProfileController::class, 'update'])->name('pharmacy-delivery.store.profile.update');

            Route::get('/payout', [PayoutController::class, 'index'])->name('pharmacy-delivery.store.payout');
            Route::post('/payout', [PayoutController::class, 'update'])->name('pharmacy-delivery.store.payout.update');

            Route::get('/team', [TeamController::class, 'index'])->name('pharmacy-delivery.store.team.index');
            Route::get('/team/list', [TeamController::class, 'list'])->name('pharmacy-delivery.store.team.list');
            Route::get('/team/meta', [TeamController::class, 'meta'])->name('pharmacy-delivery.store.team.meta');
            Route::post('/team/store', [TeamController::class, 'store'])->name('pharmacy-delivery.store.team.store');
            Route::post('/team/update/{id}', [TeamController::class, 'update'])->name('pharmacy-delivery.store.team.update');
            Route::post('/team/deactivate/{id}', [TeamController::class, 'deactivate'])->name('pharmacy-delivery.store.team.deactivate');

            Route::get('/refunds', [RefundController::class, 'index'])->name('pharmacy-delivery.store.refunds.index');
            Route::get('/refunds/list', [RefundController::class, 'list'])->name('pharmacy-delivery.store.refunds.list');

            Route::get('/prescriptions', [PrescriptionReviewController::class, 'index'])->name('pharmacy-delivery.store.prescriptions.index');
            Route::get('/prescriptions/list', [PrescriptionReviewController::class, 'list'])->name('pharmacy-delivery.store.prescriptions.list');
            Route::get('/prescriptions/{id}', [PrescriptionReviewController::class, 'show'])->name('pharmacy-delivery.store.prescriptions.show');
            Route::post('/prescriptions/{id}/review', [PrescriptionReviewController::class, 'review'])->name('pharmacy-delivery.store.prescriptions.review');

            Route::get('/documents', [DocumentHubController::class, 'index'])->name('pharmacy-delivery.store.documents.index');

            Route::get('/documents/owner', [OwnerDocumentController::class, 'index'])->name('pharmacy-delivery.store.documents.owner.index');
            Route::get('/documents/owner/upload/{documentId}', [OwnerDocumentController::class, 'uploadPage'])->name('pharmacy-delivery.store.documents.owner.upload');
            Route::post('/documents/owner/upload/{documentId}', [OwnerDocumentController::class, 'uploadStore'])->name('pharmacy-delivery.store.documents.owner.upload.store');

            Route::get('/documents/branch', [BranchDocumentController::class, 'index'])->name('pharmacy-delivery.store.documents.branch.index');
            Route::get('/documents/branch/upload/{documentId}', [BranchDocumentController::class, 'uploadPage'])->name('pharmacy-delivery.store.documents.branch.upload');
            Route::post('/documents/branch/upload/{documentId}', [BranchDocumentController::class, 'uploadStore'])->name('pharmacy-delivery.store.documents.branch.upload.store');

            Route::get('/reports', [ReportsController::class, 'index'])->name('pharmacy-delivery.store.reports.index');
            Route::get('/reports/data', [ReportsController::class, 'data'])->name('pharmacy-delivery.store.reports.data');
            Route::get('/reports/payout-history', [ReportsController::class, 'payoutHistory'])->name('pharmacy-delivery.store.reports.payout-history');
            Route::get('/reports/earnings-breakdown', [ReportsController::class, 'earningsBreakdown'])->name('pharmacy-delivery.store.reports.earnings-breakdown');

            Route::prefix('pos')->group(function () {
                Route::get('/', [PosController::class, 'index'])->name('pharmacy-delivery.store.pos.index');
                Route::get('/catalog', [PosController::class, 'catalog'])->name('pharmacy-delivery.store.pos.catalog');
                Route::post('/quote', [PosController::class, 'quote'])->name('pharmacy-delivery.store.pos.quote');
                Route::post('/orders', [PosController::class, 'storeOrder'])->name('pharmacy-delivery.store.pos.orders.store');
                Route::get('/orders/{orderId}/receipt', [PosController::class, 'receipt'])->name('pharmacy-delivery.store.pos.receipt');
            });
        });
    });
