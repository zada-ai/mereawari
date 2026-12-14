<?php

use Illuminate\Support\Facades\Route;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\AuthController as StoreAuthApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\BranchController as StoreBranchApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\CatalogController as StoreCatalogApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\CatalogImportController as StoreCatalogImportApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\ProductImportController as StoreProductImportApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\DashboardController as StoreDashboardApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\DeviceTokenController as StoreDeviceTokenApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\DocumentController as StoreDocumentApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\EarningsController as StoreEarningsApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\NotificationController as StoreNotificationApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\OrderController as StoreOrderApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\PayoutInfoController as StorePayoutInfoApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\ProfileController as StoreProfileApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\ReturnController as StoreReturnApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\ReviewController as StoreReviewApiController;
use Modules\Ecommerce\Http\Controllers\Api\V1\Store\TeamController as StoreTeamApiController;

/*
|--------------------------------------------------------------------------
| Ecommerce Store (merchant) mobile API
|--------------------------------------------------------------------------
|
| Mirrors FoodDelivery's routes/store-api.php shape, under its own
| /api/v1/ecommerce/store/* prefix (separate vendor login per the confirmed
| "fully separate vendor category" architecture decision — a merchant
| selling both products and food logs into each store app separately).
*/
Route::prefix('api/v1/ecommerce/store')
    ->middleware(['api', 'ecommerce_addon'])
    ->group(function () {
        Route::post('/login', [StoreAuthApiController::class, 'login'])->middleware('throttle:ecommerce-login')->name('ecommerce.api.store.login');
        Route::post('/forgot-password', [StoreAuthApiController::class, 'forgotPassword'])->middleware('throttle:ecommerce-login')->name('ecommerce.api.store.forgot-password');

        Route::middleware(['auth:sanctum', 'throttle:ecommerce-seller'])->group(function () {
            Route::post('/logout', [StoreAuthApiController::class, 'logout'])->name('ecommerce.api.store.logout');
            Route::get('/me', [StoreAuthApiController::class, 'me'])->name('ecommerce.api.store.me');

            Route::post('/device-token', [StoreDeviceTokenApiController::class, 'update'])->name('ecommerce.api.store.device-token.update');
            Route::get('/firebase/token', [StoreNotificationApiController::class, 'firebaseToken'])->name('ecommerce.api.store.firebase.token');

            Route::get('/dashboard/stats', [StoreDashboardApiController::class, 'stats'])->name('ecommerce.api.store.dashboard.stats');
            Route::post('/dashboard/toggle-open', [StoreDashboardApiController::class, 'toggleOpen'])->name('ecommerce.api.store.dashboard.toggle-open');

            Route::get('/catalog/product-import/template', [StoreProductImportApiController::class, 'template'])->name('ecommerce.api.store.catalog.product-import.template');
            Route::get('/catalog/product-import/export', [StoreProductImportApiController::class, 'export'])->name('ecommerce.api.store.catalog.product-import.export');
            Route::get('/catalog/product-import/batches', [StoreProductImportApiController::class, 'history'])->name('ecommerce.api.store.catalog.product-import.batches');
            Route::post('/catalog/product-import', [StoreProductImportApiController::class, 'start'])->middleware('throttle:20,1')->name('ecommerce.api.store.catalog.product-import.run');
            Route::get('/catalog/product-import/batches/{id}', [StoreProductImportApiController::class, 'show'])->name('ecommerce.api.store.catalog.product-import.show');
            Route::post('/catalog/product-import/batches/{id}/confirm', [StoreProductImportApiController::class, 'confirm'])->middleware('throttle:20,1')->name('ecommerce.api.store.catalog.product-import.confirm');
            Route::get('/catalog/product-import/batches/{id}/report', [StoreProductImportApiController::class, 'report'])->name('ecommerce.api.store.catalog.product-import.report');
            Route::get('/catalog/export', [StoreCatalogImportApiController::class, 'export'])->name('ecommerce.api.store.catalog.export');
            Route::post('/catalog/import', [StoreCatalogImportApiController::class, 'import'])->middleware('throttle:ecommerce-return')->name('ecommerce.api.store.catalog.import');
            Route::get('/catalog/meta', [StoreCatalogApiController::class, 'meta'])->name('ecommerce.api.store.catalog.meta');
            Route::get('/catalog/variants', [StoreCatalogApiController::class, 'variants'])->name('ecommerce.api.store.catalog.variants.index');
            Route::get('/catalog/products', [StoreCatalogApiController::class, 'index'])->name('ecommerce.api.store.catalog.products.index');
            Route::get('/catalog/products/{id}', [StoreCatalogApiController::class, 'show'])->name('ecommerce.api.store.catalog.products.show');
            Route::post('/catalog/products', [StoreCatalogApiController::class, 'store'])->name('ecommerce.api.store.catalog.products.store');
            Route::put('/catalog/products/{id}', [StoreCatalogApiController::class, 'update'])->name('ecommerce.api.store.catalog.products.update');
            Route::post('/catalog/products/{id}/status', [StoreCatalogApiController::class, 'updateStatus'])->name('ecommerce.api.store.catalog.products.status');
            Route::delete('/catalog/products/{id}', [StoreCatalogApiController::class, 'destroy'])->name('ecommerce.api.store.catalog.products.destroy');
            Route::post('/catalog/products/{id}/images', [StoreCatalogApiController::class, 'addImage'])->name('ecommerce.api.store.catalog.products.images.store');
            Route::patch('/catalog/products/{id}/images/{imageId}', [StoreCatalogApiController::class, 'updateImage'])->name('ecommerce.api.store.catalog.products.images.update');
            Route::delete('/catalog/products/{id}/images/{imageId}', [StoreCatalogApiController::class, 'removeImage'])->name('ecommerce.api.store.catalog.products.images.destroy');
            Route::post('/catalog/variants/{variantId}/stock', [StoreCatalogApiController::class, 'updateStock'])->name('ecommerce.api.store.catalog.variants.stock');




            Route::get('/orders', [StoreOrderApiController::class, 'index'])->name('ecommerce.api.store.orders.index');
            Route::get('/orders/{id}', [StoreOrderApiController::class, 'show'])->whereNumber('id')->name('ecommerce.api.store.orders.show');
            Route::post('/orders/{id}/confirm', [StoreOrderApiController::class, 'confirm'])->whereNumber('id')->name('ecommerce.api.store.orders.confirm');
            Route::post('/orders/{id}/reject', [StoreOrderApiController::class, 'reject'])->whereNumber('id')->name('ecommerce.api.store.orders.reject');
            Route::post('/orders/{id}/pack', [StoreOrderApiController::class, 'pack'])->whereNumber('id')->name('ecommerce.api.store.orders.pack');
            Route::get('/reviews', [StoreReviewApiController::class, 'index'])->name('ecommerce.api.store.reviews.index');
            Route::post('/reviews/{id}/reply', [StoreReviewApiController::class, 'reply'])->whereNumber('id')->name('ecommerce.api.store.reviews.reply');
            Route::post('/reviews/{id}/report', [StoreReviewApiController::class, 'report'])->whereNumber('id')->name('ecommerce.api.store.reviews.report');
            Route::get('/questions', [StoreReviewApiController::class, 'questions'])->name('ecommerce.api.store.questions.index');
            Route::post('/questions/{id}/answer', [StoreReviewApiController::class, 'answer'])->whereNumber('id')->name('ecommerce.api.store.questions.answer');
            Route::get('/earnings/export', [StoreEarningsApiController::class, 'export'])->name('ecommerce.api.store.earnings.export');
            Route::get('/earnings', [StoreEarningsApiController::class, 'summary'])->name('ecommerce.api.store.earnings');
            Route::get('/payouts', [StoreEarningsApiController::class, 'payouts'])->name('ecommerce.api.store.payouts');
            Route::get('/returns', [StoreReturnApiController::class, 'index'])->name('ecommerce.api.store.returns.index');
            Route::get('/returns/{id}', [StoreReturnApiController::class, 'show'])->whereNumber('id')->name('ecommerce.api.store.returns.show');
            Route::post('/returns/{id}/approve', [StoreReturnApiController::class, 'approve'])->whereNumber('id')->name('ecommerce.api.store.returns.approve');
            Route::post('/returns/{id}/reject', [StoreReturnApiController::class, 'reject'])->whereNumber('id')->name('ecommerce.api.store.returns.reject');
            Route::post('/returns/{id}/accept', [StoreReturnApiController::class, 'accept'])->whereNumber('id')->name('ecommerce.api.store.returns.accept');
            Route::post('/returns/{id}/problem', [StoreReturnApiController::class, 'problem'])->whereNumber('id')->name('ecommerce.api.store.returns.problem');

            Route::get('/profile', [StoreProfileApiController::class, 'show'])->name('ecommerce.api.store.profile.show');
            Route::put('/profile', [StoreProfileApiController::class, 'update'])->name('ecommerce.api.store.profile.update');

            Route::get('/payout-info', [StorePayoutInfoApiController::class, 'show'])->name('ecommerce.api.store.payout-info.show');
            Route::post('/payout-info', [StorePayoutInfoApiController::class, 'update'])->name('ecommerce.api.store.payout-info.update');




            Route::get('/branches', [StoreBranchApiController::class, 'index'])->name('ecommerce.api.store.branches.index');
            Route::post('/branches/switch', [StoreBranchApiController::class, 'switchBranch'])->name('ecommerce.api.store.branches.switch');

            Route::get('/documents/owner', [StoreDocumentApiController::class, 'ownerIndex'])->name('ecommerce.api.store.documents.owner.index');
            Route::post('/documents/owner/{documentId}', [StoreDocumentApiController::class, 'ownerUpload'])->name('ecommerce.api.store.documents.owner.upload');
            Route::get('/documents/branch', [StoreDocumentApiController::class, 'branchIndex'])->name('ecommerce.api.store.documents.branch.index');
            Route::post('/documents/branch/{documentId}', [StoreDocumentApiController::class, 'branchUpload'])->name('ecommerce.api.store.documents.branch.upload');

            Route::get('/team', [StoreTeamApiController::class, 'index'])->name('ecommerce.api.store.team.index');
            Route::post('/team', [StoreTeamApiController::class, 'store'])->name('ecommerce.api.store.team.store');
            Route::put('/team/{id}', [StoreTeamApiController::class, 'update'])->name('ecommerce.api.store.team.update');
            Route::post('/team/{id}/deactivate', [StoreTeamApiController::class, 'deactivate'])->name('ecommerce.api.store.team.deactivate');

        });
    });
