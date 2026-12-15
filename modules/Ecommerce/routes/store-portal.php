<?php

use Illuminate\Support\Facades\Route;
use Modules\Ecommerce\Http\Controllers\Store\AuthController;
use Modules\Ecommerce\Http\Controllers\Store\BranchController;
use Modules\Ecommerce\Http\Controllers\Store\BranchDocumentController;
use Modules\Ecommerce\Http\Controllers\Store\CatalogController;
use Modules\Ecommerce\Http\Controllers\Store\ProductImportController;
use Modules\Ecommerce\Http\Controllers\Store\CatalogProductController;
use Modules\Ecommerce\Http\Controllers\Store\DashboardController;
use Modules\Ecommerce\Http\Controllers\Store\DocumentHubController;
use Modules\Ecommerce\Http\Controllers\Store\NotificationController;
use Modules\Ecommerce\Http\Controllers\Store\OwnerDocumentController;
use Modules\Ecommerce\Http\Controllers\Store\PayoutController;
use Modules\Ecommerce\Http\Controllers\Store\ProfileController;
use Modules\Ecommerce\Http\Controllers\Store\PromoCodeController;
use Modules\Ecommerce\Http\Controllers\Store\SalesPageController;
use Modules\Ecommerce\Http\Controllers\Store\TeamController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\CatalogImportController as SalesCatalogImportController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\EarningsController as SalesEarningsController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\OrderController as SalesOrderController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\ReturnController as SalesReturnController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\ReviewController as SalesReviewController;

/*
|--------------------------------------------------------------------------
| Ecommerce store portal (Phase 6: POS)
|--------------------------------------------------------------------------
|
| Login itself lives at the shared /store/login (routes/web/store-portal.php,
| App\Http\Controllers\StorePortal\AuthController) — this file only owns
| Ecommerce's own portal pages once a session already exists. Mirrors
| modules/FoodDelivery/routes/store-portal.php's shape; grows one phase at a
| time — see the store-portal build plan.
*/
Route::prefix('ecommerce/store')
    ->middleware(['web', 'ecommerce_addon'])
    ->group(function () {
        Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'ecommerce_store_portal'])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout'])->name('ecommerce.store.logout');

            Route::get('/dashboard', [DashboardController::class, 'index'])->name('ecommerce.store.dashboard');
            Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->name('ecommerce.store.dashboard.stats');
            Route::post('/dashboard/toggle-open', [DashboardController::class, 'toggleOpen'])->name('ecommerce.store.dashboard.toggle-open');

            Route::get('/branches', [BranchController::class, 'index'])->name('ecommerce.store.branches');
            Route::post('/branches/switch', [BranchController::class, 'switchBranch'])->name('ecommerce.store.branches.switch');


            Route::post('/notifications/clear', [NotificationController::class, 'clearAll'])->name('ecommerce.store.notifications.clear');
            Route::delete('/notifications/{notificationId}', [NotificationController::class, 'destroy'])->name('ecommerce.store.notifications.destroy');
            Route::get('/firebase/token', [NotificationController::class, 'firebaseToken'])->name('ecommerce.store.firebase.token');

            Route::get('/catalog', [CatalogController::class, 'index'])->name('ecommerce.store.catalog.index');
            Route::get('/catalog/bulk', [SalesCatalogImportController::class, 'page'])->name('ecommerce.store.catalog.bulk');
            Route::get('/catalog/list', [CatalogController::class, 'list'])->name('ecommerce.store.catalog.list');

            Route::prefix('catalog/product-import')->group(function () {
                Route::get('/', [ProductImportController::class, 'page'])->name('ecommerce.store.catalog.product-import');
                Route::get('/template', [ProductImportController::class, 'template'])->name('ecommerce.store.catalog.product-import.template');
                Route::get('/export', [ProductImportController::class, 'export'])->name('ecommerce.store.catalog.product-import.export');
                Route::get('/batches', [ProductImportController::class, 'history'])->name('ecommerce.store.catalog.product-import.batches');
                Route::post('/', [ProductImportController::class, 'start'])->middleware('throttle:20,1')->name('ecommerce.store.catalog.product-import.run');
                Route::get('/batches/{id}', [ProductImportController::class, 'show'])->name('ecommerce.store.catalog.product-import.batches.show');
                Route::post('/batches/{id}/confirm', [ProductImportController::class, 'confirm'])->middleware('throttle:20,1')->name('ecommerce.store.catalog.product-import.batches.confirm');
                Route::get('/batches/{id}/report', [ProductImportController::class, 'report'])->name('ecommerce.store.catalog.product-import.batches.report');
            });



            Route::prefix('catalog/products')->group(function () {
                Route::get('/create', [CatalogProductController::class, 'create'])->name('ecommerce.store.catalog.products.create');
                Route::post('/store', [CatalogProductController::class, 'store'])->name('ecommerce.store.catalog.products.store');
                Route::get('/edit/{id}', [CatalogProductController::class, 'edit'])->name('ecommerce.store.catalog.products.edit');
                Route::post('/update/{id}', [CatalogProductController::class, 'update'])->name('ecommerce.store.catalog.products.update');
                Route::delete('/delete/{id}', [CatalogProductController::class, 'destroy'])->name('ecommerce.store.catalog.products.delete');
                Route::post('/{id}/images', [CatalogProductController::class, 'addImage'])->name('ecommerce.store.catalog.products.images.store');
                Route::patch('/{id}/images/{imageId}', [CatalogProductController::class, 'updateImage'])->name('ecommerce.store.catalog.products.images.update');
                Route::delete('/{id}/images/{imageId}', [CatalogProductController::class, 'removeImage'])->name('ecommerce.store.catalog.products.images.delete');
                Route::post('/variants/{variantId}/stock', [CatalogProductController::class, 'updateStock'])->name('ecommerce.store.catalog.products.stock');
                Route::post('/update-status', [CatalogProductController::class, 'updateStatus'])->name('ecommerce.store.catalog.products.updateStatus');
            });



            Route::get('/orders', [SalesPageController::class, 'orders'])->name('ecommerce.store.orders');
            Route::get('/returns', [SalesPageController::class, 'returns'])->name('ecommerce.store.returns');
            Route::get('/reviews', [SalesPageController::class, 'reviews'])->name('ecommerce.store.reviews');
            Route::get('/earnings', [SalesPageController::class, 'earnings'])->name('ecommerce.store.earnings');

            // Data and actions of those pages: the seller API controllers, under the portal session.
            Route::prefix('data')->middleware('throttle:ecommerce-seller')->group(function () {
                Route::get('/orders', [SalesOrderController::class, 'index'])->name('ecommerce.store.data.orders.index');
                Route::post('/orders/{id}/confirm', [SalesOrderController::class, 'confirm'])->whereNumber('id')->name('ecommerce.store.data.orders.confirm');
                Route::post('/orders/{id}/reject', [SalesOrderController::class, 'reject'])->whereNumber('id')->name('ecommerce.store.data.orders.reject');
                Route::post('/orders/{id}/pack', [SalesOrderController::class, 'pack'])->whereNumber('id')->name('ecommerce.store.data.orders.pack');

                Route::get('/returns', [SalesReturnController::class, 'index'])->name('ecommerce.store.data.returns.index');
                Route::post('/returns/{id}/approve', [SalesReturnController::class, 'approve'])->whereNumber('id')->name('ecommerce.store.data.returns.approve');
                Route::post('/returns/{id}/reject', [SalesReturnController::class, 'reject'])->whereNumber('id')->name('ecommerce.store.data.returns.reject');
                Route::post('/returns/{id}/accept', [SalesReturnController::class, 'accept'])->whereNumber('id')->name('ecommerce.store.data.returns.accept');
                Route::post('/returns/{id}/problem', [SalesReturnController::class, 'problem'])->whereNumber('id')->name('ecommerce.store.data.returns.problem');

                Route::get('/catalog/export', [SalesCatalogImportController::class, 'export'])->name('ecommerce.store.data.catalog.export');
                Route::post('/catalog/import', [SalesCatalogImportController::class, 'import'])->middleware('throttle:ecommerce-return')->name('ecommerce.store.data.catalog.import');

                Route::get('/earnings/export', [SalesEarningsController::class, 'export'])->name('ecommerce.store.data.earnings.export');
                Route::get('/earnings', [SalesEarningsController::class, 'summary'])->name('ecommerce.store.data.earnings');
                Route::get('/payouts', [SalesEarningsController::class, 'payouts'])->name('ecommerce.store.data.payouts');

                Route::get('/reviews', [SalesReviewController::class, 'index'])->name('ecommerce.store.data.reviews.index');
                Route::post('/reviews/{id}/reply', [SalesReviewController::class, 'reply'])->whereNumber('id')->name('ecommerce.store.data.reviews.reply');
                Route::post('/reviews/{id}/report', [SalesReviewController::class, 'report'])->whereNumber('id')->name('ecommerce.store.data.reviews.report');
                Route::get('/questions', [SalesReviewController::class, 'questions'])->name('ecommerce.store.data.questions.index');
                Route::post('/questions/{id}/answer', [SalesReviewController::class, 'answer'])->whereNumber('id')->name('ecommerce.store.data.questions.answer');
            });

            Route::get('/promo-codes', [PromoCodeController::class, 'index'])->name('ecommerce.store.promo-codes');
            Route::prefix('promo-codes')->middleware('throttle:ecommerce-seller')->group(function () {
                Route::get('/list', [PromoCodeController::class, 'list'])->name('ecommerce.store.promo-codes.list');
                Route::get('/products', [PromoCodeController::class, 'products'])->name('ecommerce.store.promo-codes.products');
                Route::post('/store', [PromoCodeController::class, 'store'])->name('ecommerce.store.promo-codes.store');
                Route::post('/update/{id}', [PromoCodeController::class, 'update'])->whereNumber('id')->name('ecommerce.store.promo-codes.update');
                Route::post('/toggle/{id}', [PromoCodeController::class, 'toggle'])->whereNumber('id')->name('ecommerce.store.promo-codes.toggle');
            });

            Route::get('/profile', [ProfileController::class, 'edit'])->name('ecommerce.store.profile');
            Route::post('/profile', [ProfileController::class, 'update'])->name('ecommerce.store.profile.update');

            Route::get('/payout', [PayoutController::class, 'index'])->name('ecommerce.store.payout');
            Route::post('/payout', [PayoutController::class, 'update'])->name('ecommerce.store.payout.update');

            Route::get('/team', [TeamController::class, 'index'])->name('ecommerce.store.team.index');
            Route::get('/team/list', [TeamController::class, 'list'])->name('ecommerce.store.team.list');
            Route::get('/team/meta', [TeamController::class, 'meta'])->name('ecommerce.store.team.meta');
            Route::post('/team/store', [TeamController::class, 'store'])->name('ecommerce.store.team.store');
            Route::post('/team/update/{id}', [TeamController::class, 'update'])->name('ecommerce.store.team.update');
            Route::post('/team/deactivate/{id}', [TeamController::class, 'deactivate'])->name('ecommerce.store.team.deactivate');


            Route::get('/documents', [DocumentHubController::class, 'index'])->name('ecommerce.store.documents.index');

            Route::get('/documents/owner', [OwnerDocumentController::class, 'index'])->name('ecommerce.store.documents.owner.index');
            Route::get('/documents/owner/upload/{documentId}', [OwnerDocumentController::class, 'uploadPage'])->name('ecommerce.store.documents.owner.upload');
            Route::post('/documents/owner/upload/{documentId}', [OwnerDocumentController::class, 'uploadStore'])->name('ecommerce.store.documents.owner.upload.store');

            Route::get('/documents/branch', [BranchDocumentController::class, 'index'])->name('ecommerce.store.documents.branch.index');
            Route::get('/documents/branch/upload/{documentId}', [BranchDocumentController::class, 'uploadPage'])->name('ecommerce.store.documents.branch.upload');
            Route::post('/documents/branch/upload/{documentId}', [BranchDocumentController::class, 'uploadStore'])->name('ecommerce.store.documents.branch.upload.store');


        });
    });
