<?php

use Illuminate\Support\Facades\Route;
use Modules\Grocery\Http\Controllers\Store\AuthController;
use Modules\Grocery\Http\Controllers\Store\BranchController;
use Modules\Grocery\Http\Controllers\Store\BranchDocumentController;
use Modules\Grocery\Http\Controllers\Store\CatalogCategoryController;
use Modules\Grocery\Http\Controllers\Store\CatalogController;
use Modules\Grocery\Http\Controllers\Store\CatalogImportController;
use Modules\Grocery\Http\Controllers\Store\CatalogProductController;
use Modules\Grocery\Http\Controllers\Store\DashboardController;
use Modules\Grocery\Http\Controllers\Store\DocumentHubController;
use Modules\Grocery\Http\Controllers\Store\NotificationController;
use Modules\Grocery\Http\Controllers\Store\OfferController;
use Modules\Grocery\Http\Controllers\Store\OrderController;
use Modules\Grocery\Http\Controllers\Store\OwnerDocumentController;
use Modules\Grocery\Http\Controllers\Store\PayoutController;
use Modules\Grocery\Http\Controllers\Store\PosController;
use Modules\Grocery\Http\Controllers\Store\PromoCodeController;
use Modules\Grocery\Http\Controllers\Store\ProfileController;
use Modules\Grocery\Http\Controllers\Store\RefundController;
use Modules\Grocery\Http\Controllers\Store\ReportsController;
use Modules\Grocery\Http\Controllers\Store\TeamController;

/*
|--------------------------------------------------------------------------
| Grocery store portal (Phase 6: POS)
|--------------------------------------------------------------------------
|
| Login itself lives at the shared /store/login (routes/web/store-portal.php,
| App\Http\Controllers\StorePortal\AuthController) — this file only owns
| Grocery's own portal pages once a session already exists. Mirrors
| modules/FoodDelivery/routes/store-portal.php's shape; grows one phase at a
| time — see the store-portal build plan.
*/
Route::prefix('grocery-delivery/store')
    ->middleware(['web', 'grocery_addon'])
    ->group(function () {
        Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'grocery_store_portal'])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout'])->name('grocery-delivery.store.logout');

            Route::get('/dashboard', [DashboardController::class, 'index'])->name('grocery-delivery.store.dashboard');
            Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->name('grocery-delivery.store.dashboard.stats');
            Route::post('/dashboard/toggle-open', [DashboardController::class, 'toggleOpen'])->name('grocery-delivery.store.dashboard.toggle-open');

            Route::get('/branches', [BranchController::class, 'index'])->name('grocery-delivery.store.branches');
            Route::post('/branches/switch', [BranchController::class, 'switchBranch'])->name('grocery-delivery.store.branches.switch');

            Route::get('/orders', [OrderController::class, 'index'])->name('grocery-delivery.store.orders.index');
            Route::get('/orders/list', [OrderController::class, 'list'])->name('grocery-delivery.store.orders.list');
            Route::get('/orders/export', [OrderController::class, 'export'])->name('grocery-delivery.store.orders.export');
            Route::post('/orders/process-expired', [OrderController::class, 'processExpired'])->name('grocery-delivery.store.orders.process-expired');
            Route::get('/orders/{orderId}', [OrderController::class, 'show'])->name('grocery-delivery.store.orders.show');
            Route::post('/orders/{orderId}/accept', [OrderController::class, 'accept'])->name('grocery-delivery.store.orders.accept');
            Route::post('/orders/{orderId}/reject', [OrderController::class, 'reject'])->name('grocery-delivery.store.orders.reject');
            Route::post('/orders/{orderId}/picking', [OrderController::class, 'picking'])->name('grocery-delivery.store.orders.picking');
            Route::post('/orders/{orderId}/packed', [OrderController::class, 'packed'])->name('grocery-delivery.store.orders.packed');
            Route::post('/orders/{orderId}/ready', [OrderController::class, 'ready'])->name('grocery-delivery.store.orders.ready');
            Route::post('/orders/{orderId}/complete', [OrderController::class, 'complete'])->name('grocery-delivery.store.orders.complete');

            Route::post('/notifications/clear', [NotificationController::class, 'clearAll'])->name('grocery-delivery.store.notifications.clear');
            Route::delete('/notifications/{notificationId}', [NotificationController::class, 'destroy'])->name('grocery-delivery.store.notifications.destroy');
            Route::get('/firebase/token', [NotificationController::class, 'firebaseToken'])->name('grocery-delivery.store.firebase.token');

            Route::get('/catalog', [CatalogController::class, 'index'])->name('grocery-delivery.store.catalog.index');
            Route::get('/catalog/list', [CatalogController::class, 'list'])->name('grocery-delivery.store.catalog.list');

            Route::prefix('catalog/import')->group(function () {
                Route::get('/', [CatalogImportController::class, 'page'])->name('grocery-delivery.store.catalog.import');
                Route::get('/template', [CatalogImportController::class, 'template'])->name('grocery-delivery.store.catalog.import.template');
                Route::get('/export', [CatalogImportController::class, 'export'])->name('grocery-delivery.store.catalog.import.export');
                Route::get('/batches', [CatalogImportController::class, 'history'])->name('grocery-delivery.store.catalog.import.batches');
                Route::post('/', [CatalogImportController::class, 'start'])->middleware('throttle:20,1')->name('grocery-delivery.store.catalog.import.run');
                Route::get('/batches/{id}', [CatalogImportController::class, 'show'])->name('grocery-delivery.store.catalog.import.batches.show');
                Route::post('/batches/{id}/confirm', [CatalogImportController::class, 'confirm'])->middleware('throttle:20,1')->name('grocery-delivery.store.catalog.import.batches.confirm');
                Route::get('/batches/{id}/report', [CatalogImportController::class, 'report'])->name('grocery-delivery.store.catalog.import.batches.report');
            });

            Route::prefix('catalog/categories')->group(function () {
                Route::get('/create', [CatalogCategoryController::class, 'create'])->name('grocery-delivery.store.catalog.categories.create');
                Route::post('/store', [CatalogCategoryController::class, 'store'])->name('grocery-delivery.store.catalog.categories.store');
                Route::get('/edit/{id}', [CatalogCategoryController::class, 'edit'])->name('grocery-delivery.store.catalog.categories.edit');
                Route::post('/update/{id}', [CatalogCategoryController::class, 'update'])->name('grocery-delivery.store.catalog.categories.update');
                Route::delete('/delete/{id}', [CatalogCategoryController::class, 'destroy'])->name('grocery-delivery.store.catalog.categories.delete');
                Route::post('/update-status', [CatalogCategoryController::class, 'updateStatus'])->name('grocery-delivery.store.catalog.categories.updateStatus');
            });

            Route::prefix('catalog/products')->group(function () {
                Route::get('/create', [CatalogProductController::class, 'create'])->name('grocery-delivery.store.catalog.products.create');
                Route::post('/store', [CatalogProductController::class, 'store'])->name('grocery-delivery.store.catalog.products.store');
                Route::get('/edit/{id}', [CatalogProductController::class, 'edit'])->name('grocery-delivery.store.catalog.products.edit');
                Route::post('/update/{id}', [CatalogProductController::class, 'update'])->name('grocery-delivery.store.catalog.products.update');
                Route::delete('/delete/{id}', [CatalogProductController::class, 'destroy'])->name('grocery-delivery.store.catalog.products.delete');
                Route::post('/update-status', [CatalogProductController::class, 'updateStatus'])->name('grocery-delivery.store.catalog.products.updateStatus');
            });

            Route::prefix('promo-codes')->group(function () {
                Route::get('/', [PromoCodeController::class, 'index'])->name('grocery-delivery.store.promo-codes.index');
                Route::get('/list', [PromoCodeController::class, 'list'])->name('grocery-delivery.store.promo-codes.list');
                Route::get('/create', [PromoCodeController::class, 'create'])->name('grocery-delivery.store.promo-codes.create');
                Route::post('/store', [PromoCodeController::class, 'store'])->name('grocery-delivery.store.promo-codes.store');
                Route::get('/edit/{id}', [PromoCodeController::class, 'edit'])->name('grocery-delivery.store.promo-codes.edit');
                Route::post('/update/{id}', [PromoCodeController::class, 'update'])->name('grocery-delivery.store.promo-codes.update');
                Route::delete('/delete/{id}', [PromoCodeController::class, 'destroy'])->name('grocery-delivery.store.promo-codes.delete');
                Route::post('/update-status', [PromoCodeController::class, 'updateStatus'])->name('grocery-delivery.store.promo-codes.updateStatus');
                Route::get('/store-catalog', [PromoCodeController::class, 'storeCatalog'])->name('grocery-delivery.store.promo-codes.storeCatalog');
                Route::get('/{id}/usages', [PromoCodeController::class, 'usages'])->name('grocery-delivery.store.promo-codes.usages');
            });

            Route::prefix('offers')->group(function () {
                Route::get('/', [OfferController::class, 'index'])->name('grocery-delivery.store.offers.index');
                Route::get('/list', [OfferController::class, 'list'])->name('grocery-delivery.store.offers.list');
                Route::get('/create', [OfferController::class, 'create'])->name('grocery-delivery.store.offers.create');
                Route::post('/store', [OfferController::class, 'store'])->name('grocery-delivery.store.offers.store');
                Route::get('/edit/{id}', [OfferController::class, 'edit'])->name('grocery-delivery.store.offers.edit');
                Route::post('/update/{id}', [OfferController::class, 'update'])->name('grocery-delivery.store.offers.update');
                Route::delete('/delete/{id}', [OfferController::class, 'destroy'])->name('grocery-delivery.store.offers.delete');
                Route::post('/update-status', [OfferController::class, 'updateStatus'])->name('grocery-delivery.store.offers.updateStatus');
            });

            Route::get('/profile', [ProfileController::class, 'edit'])->name('grocery-delivery.store.profile');
            Route::post('/profile', [ProfileController::class, 'update'])->name('grocery-delivery.store.profile.update');

            Route::get('/payout', [PayoutController::class, 'index'])->name('grocery-delivery.store.payout');
            Route::post('/payout', [PayoutController::class, 'update'])->name('grocery-delivery.store.payout.update');

            Route::get('/team', [TeamController::class, 'index'])->name('grocery-delivery.store.team.index');
            Route::get('/team/list', [TeamController::class, 'list'])->name('grocery-delivery.store.team.list');
            Route::get('/team/meta', [TeamController::class, 'meta'])->name('grocery-delivery.store.team.meta');
            Route::post('/team/store', [TeamController::class, 'store'])->name('grocery-delivery.store.team.store');
            Route::post('/team/update/{id}', [TeamController::class, 'update'])->name('grocery-delivery.store.team.update');
            Route::post('/team/deactivate/{id}', [TeamController::class, 'deactivate'])->name('grocery-delivery.store.team.deactivate');

            Route::get('/refunds', [RefundController::class, 'index'])->name('grocery-delivery.store.refunds.index');
            Route::get('/refunds/list', [RefundController::class, 'list'])->name('grocery-delivery.store.refunds.list');

            Route::get('/documents', [DocumentHubController::class, 'index'])->name('grocery-delivery.store.documents.index');

            Route::get('/documents/owner', [OwnerDocumentController::class, 'index'])->name('grocery-delivery.store.documents.owner.index');
            Route::get('/documents/owner/upload/{documentId}', [OwnerDocumentController::class, 'uploadPage'])->name('grocery-delivery.store.documents.owner.upload');
            Route::post('/documents/owner/upload/{documentId}', [OwnerDocumentController::class, 'uploadStore'])->name('grocery-delivery.store.documents.owner.upload.store');

            Route::get('/documents/branch', [BranchDocumentController::class, 'index'])->name('grocery-delivery.store.documents.branch.index');
            Route::get('/documents/branch/upload/{documentId}', [BranchDocumentController::class, 'uploadPage'])->name('grocery-delivery.store.documents.branch.upload');
            Route::post('/documents/branch/upload/{documentId}', [BranchDocumentController::class, 'uploadStore'])->name('grocery-delivery.store.documents.branch.upload.store');

            Route::get('/reports', [ReportsController::class, 'index'])->name('grocery-delivery.store.reports.index');
            Route::get('/reports/data', [ReportsController::class, 'data'])->name('grocery-delivery.store.reports.data');
            Route::get('/reports/payout-history', [ReportsController::class, 'payoutHistory'])->name('grocery-delivery.store.reports.payout-history');
            Route::get('/reports/earnings-breakdown', [ReportsController::class, 'earningsBreakdown'])->name('grocery-delivery.store.reports.earnings-breakdown');

            Route::prefix('pos')->group(function () {
                Route::get('/', [PosController::class, 'index'])->name('grocery-delivery.store.pos.index');
                Route::get('/catalog', [PosController::class, 'catalog'])->name('grocery-delivery.store.pos.catalog');
                Route::post('/quote', [PosController::class, 'quote'])->name('grocery-delivery.store.pos.quote');
                Route::post('/orders', [PosController::class, 'storeOrder'])->name('grocery-delivery.store.pos.orders.store');
                Route::get('/orders/{orderId}/receipt', [PosController::class, 'receipt'])->name('grocery-delivery.store.pos.receipt');
            });
        });
    });
