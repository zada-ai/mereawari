<?php

use Illuminate\Support\Facades\Route;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\MenuImportController as MenuImportStoreApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\AuthController as StoreAuthApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\BranchController as StoreBranchApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\DashboardController as StoreDashboardApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\DeviceTokenController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\DocumentController as StoreDocumentApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\MenuController as StoreMenuApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\MenuCustomizationController as StoreMenuCustomizationApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\NotificationController as StoreNotificationApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\OfferController as StoreOfferApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\OrderController as StoreOrderApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\PayoutInfoController as StorePayoutInfoApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\PosController as StorePosApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\ProfileController as StoreProfileApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\PromoCodeController as StorePromoCodeApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\RefundController as StoreRefundApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\ReportsController as StoreReportsApiController;
use Modules\FoodDelivery\Http\Controllers\Api\V1\Store\TeamController as StoreTeamApiController;

Route::prefix('api/v1/store')
    ->middleware(['api', 'food_delivery_addon'])
    ->group(function () {
        Route::post('/login', [StoreAuthApiController::class, 'login'])->name('food-delivery.api.store.login');
        Route::post('/forgot-password', [StoreAuthApiController::class, 'forgotPassword'])->name('food-delivery.api.store.forgot-password');

        Route::middleware(['auth:sanctum'])->group(function () {
            Route::post('/logout', [StoreAuthApiController::class, 'logout'])->name('food-delivery.api.store.logout');
            Route::get('/me', [StoreAuthApiController::class, 'me'])->name('food-delivery.api.store.me');

            Route::post('/device-token', [DeviceTokenController::class, 'update'])->name('food-delivery.api.store.device-token.update');
            Route::get('/firebase/token', [StoreNotificationApiController::class, 'firebaseToken'])->name('food-delivery.api.store.firebase.token');

            Route::get('/dashboard/stats', [StoreDashboardApiController::class, 'stats'])->name('food-delivery.api.store.dashboard.stats');
            Route::post('/dashboard/toggle-open', [StoreDashboardApiController::class, 'toggleOpen'])->name('food-delivery.api.store.dashboard.toggle-open');

            Route::get('/menu/import/template', [MenuImportStoreApiController::class, 'template'])->name('food-delivery.api.store.menu.import.template');
            Route::get('/menu/import/export', [MenuImportStoreApiController::class, 'export'])->name('food-delivery.api.store.menu.import.export');
            Route::get('/menu/import/batches', [MenuImportStoreApiController::class, 'history'])->name('food-delivery.api.store.menu.import.batches');
            Route::post('/menu/import', [MenuImportStoreApiController::class, 'start'])->middleware('throttle:20,1')->name('food-delivery.api.store.menu.import.run');
            Route::get('/menu/import/batches/{id}', [MenuImportStoreApiController::class, 'show'])->name('food-delivery.api.store.menu.import.show');
            Route::post('/menu/import/batches/{id}/confirm', [MenuImportStoreApiController::class, 'confirm'])->middleware('throttle:20,1')->name('food-delivery.api.store.menu.import.confirm');
            Route::get('/menu/import/batches/{id}/report', [MenuImportStoreApiController::class, 'report'])->name('food-delivery.api.store.menu.import.report');
            Route::get('/menu', [StoreMenuApiController::class, 'index'])->name('food-delivery.api.store.menu.index');
            Route::post('/menu/categories', [StoreMenuApiController::class, 'storeCategory'])->name('food-delivery.api.store.menu.categories.store');
            Route::put('/menu/categories/{id}', [StoreMenuApiController::class, 'updateCategory'])->name('food-delivery.api.store.menu.categories.update');
            Route::delete('/menu/categories/{id}', [StoreMenuApiController::class, 'destroyCategory'])->name('food-delivery.api.store.menu.categories.destroy');
            Route::post('/menu/categories/toggle', [StoreMenuApiController::class, 'toggleCategory'])->name('food-delivery.api.store.menu.categories.toggle');
            Route::post('/menu/items', [StoreMenuApiController::class, 'storeItem'])->name('food-delivery.api.store.menu.items.store');
            Route::put('/menu/items/{id}', [StoreMenuApiController::class, 'updateItem'])->name('food-delivery.api.store.menu.items.update');
            Route::delete('/menu/items/{id}', [StoreMenuApiController::class, 'destroyItem'])->name('food-delivery.api.store.menu.items.destroy');
            Route::post('/menu/items/toggle', [StoreMenuApiController::class, 'toggleItem'])->name('food-delivery.api.store.menu.items.toggle');
            Route::get('/menu/items/{id}/customize', [StoreMenuCustomizationApiController::class, 'show'])->name('food-delivery.api.store.menu.items.customize.show');
            Route::post('/menu/items/{id}/customize/sync', [StoreMenuCustomizationApiController::class, 'sync'])->name('food-delivery.api.store.menu.items.customize.sync');

            Route::get('/profile', [StoreProfileApiController::class, 'show'])->name('food-delivery.api.store.profile.show');
            Route::put('/profile', [StoreProfileApiController::class, 'update'])->name('food-delivery.api.store.profile.update');

            Route::get('/payout-info', [StorePayoutInfoApiController::class, 'show'])->name('food-delivery.api.store.payout-info.show');
            Route::post('/payout-info', [StorePayoutInfoApiController::class, 'update'])->name('food-delivery.api.store.payout-info.update');

            Route::get('/promo-codes', [StorePromoCodeApiController::class, 'index'])->name('food-delivery.api.store.promo-codes.index');
            Route::post('/promo-codes', [StorePromoCodeApiController::class, 'store'])->name('food-delivery.api.store.promo-codes.store');
            Route::get('/promo-codes/{id}', [StorePromoCodeApiController::class, 'show'])->name('food-delivery.api.store.promo-codes.show');
            Route::put('/promo-codes/{id}', [StorePromoCodeApiController::class, 'update'])->name('food-delivery.api.store.promo-codes.update');
            Route::delete('/promo-codes/{id}', [StorePromoCodeApiController::class, 'destroy'])->name('food-delivery.api.store.promo-codes.destroy');
            Route::get('/promo-codes/{id}/usages', [StorePromoCodeApiController::class, 'usages'])->name('food-delivery.api.store.promo-codes.usages');

            Route::get('/offers', [StoreOfferApiController::class, 'index'])->name('food-delivery.api.store.offers.index');
            Route::post('/offers', [StoreOfferApiController::class, 'store'])->name('food-delivery.api.store.offers.store');
            Route::put('/offers/{id}', [StoreOfferApiController::class, 'update'])->name('food-delivery.api.store.offers.update');
            Route::delete('/offers/{id}', [StoreOfferApiController::class, 'destroy'])->name('food-delivery.api.store.offers.destroy');

            Route::get('/refunds', [StoreRefundApiController::class, 'index'])->name('food-delivery.api.store.refunds.index');
            Route::get('/reports/stats', [StoreReportsApiController::class, 'stats'])->name('food-delivery.api.store.reports.stats');
            Route::get('/reports/payout-history', [StoreReportsApiController::class, 'payoutHistory'])->name('food-delivery.api.store.reports.payout-history');
            Route::get('/reports/earnings-breakdown', [StoreReportsApiController::class, 'earningsBreakdown'])->name('food-delivery.api.store.reports.earnings-breakdown');

            Route::get('/branches', [StoreBranchApiController::class, 'index'])->name('food-delivery.api.store.branches.index');
            Route::post('/branches/switch', [StoreBranchApiController::class, 'switchBranch'])->name('food-delivery.api.store.branches.switch');

            Route::get('/documents/owner', [StoreDocumentApiController::class, 'ownerIndex'])->name('food-delivery.api.store.documents.owner.index');
            Route::post('/documents/owner/{documentId}', [StoreDocumentApiController::class, 'ownerUpload'])->name('food-delivery.api.store.documents.owner.upload');
            Route::get('/documents/branch', [StoreDocumentApiController::class, 'branchIndex'])->name('food-delivery.api.store.documents.branch.index');
            Route::post('/documents/branch/{documentId}', [StoreDocumentApiController::class, 'branchUpload'])->name('food-delivery.api.store.documents.branch.upload');

            Route::get('/team', [StoreTeamApiController::class, 'index'])->name('food-delivery.api.store.team.index');
            Route::post('/team', [StoreTeamApiController::class, 'store'])->name('food-delivery.api.store.team.store');
            Route::put('/team/{id}', [StoreTeamApiController::class, 'update'])->name('food-delivery.api.store.team.update');
            Route::post('/team/{id}/deactivate', [StoreTeamApiController::class, 'deactivate'])->name('food-delivery.api.store.team.deactivate');

            Route::get('/pos/catalog', [StorePosApiController::class, 'catalog'])->name('food-delivery.api.store.pos.catalog');
            Route::post('/pos/quote', [StorePosApiController::class, 'quote'])->name('food-delivery.api.store.pos.quote');
            Route::post('/pos/orders', [StorePosApiController::class, 'storeOrder'])->name('food-delivery.api.store.pos.orders.store');
            Route::get('/pos/orders/{orderId}/receipt', [StorePosApiController::class, 'receipt'])->name('food-delivery.api.store.pos.orders.receipt');

            Route::get('/orders', [StoreOrderApiController::class, 'index'])->name('food-delivery.api.store.orders.index');
            Route::get('/orders/export', [StoreOrderApiController::class, 'export'])->name('food-delivery.api.store.orders.export');
            Route::post('/orders/process-expired', [StoreOrderApiController::class, 'processExpired'])->name('food-delivery.api.store.orders.process-expired');
            Route::get('/orders/{orderId}', [StoreOrderApiController::class, 'show'])->name('food-delivery.api.store.orders.show');
            Route::post('/orders/{orderId}/accept', [StoreOrderApiController::class, 'accept'])->name('food-delivery.api.store.orders.accept');
            Route::post('/orders/{orderId}/reject', [StoreOrderApiController::class, 'reject'])->name('food-delivery.api.store.orders.reject');
            Route::post('/orders/{orderId}/preparing', [StoreOrderApiController::class, 'preparing'])->name('food-delivery.api.store.orders.preparing');
            Route::post('/orders/{orderId}/ready', [StoreOrderApiController::class, 'ready'])->name('food-delivery.api.store.orders.ready');
            Route::post('/orders/{orderId}/complete', [StoreOrderApiController::class, 'complete'])->name('food-delivery.api.store.orders.complete');
        });
    });
