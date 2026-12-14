<?php

use Illuminate\Support\Facades\Route;
use Modules\FoodDelivery\Http\Controllers\Store\AuthController;
use Modules\FoodDelivery\Http\Controllers\Store\BranchController;
use Modules\FoodDelivery\Http\Controllers\Store\BranchDocumentController;
use Modules\FoodDelivery\Http\Controllers\Store\DashboardController;
use Modules\FoodDelivery\Http\Controllers\Store\DocumentHubController;
use Modules\FoodDelivery\Http\Controllers\Store\MenuCategoryController;
use Modules\FoodDelivery\Http\Controllers\Store\MenuController;
use Modules\FoodDelivery\Http\Controllers\Store\MenuImportController;
use Modules\FoodDelivery\Http\Controllers\Store\MenuItemController;
use Modules\FoodDelivery\Http\Controllers\Store\MenuItemCustomizationController;
use Modules\FoodDelivery\Http\Controllers\Store\NotificationController;
use Modules\FoodDelivery\Http\Controllers\Store\OfferController;
use Modules\FoodDelivery\Http\Controllers\Store\OrderController;
use Modules\FoodDelivery\Http\Controllers\Store\OwnerDocumentController;
use Modules\FoodDelivery\Http\Controllers\Store\PosController;
use Modules\FoodDelivery\Http\Controllers\Store\ProfileController;
use Modules\FoodDelivery\Http\Controllers\Store\PromoCodeController;
use Modules\FoodDelivery\Http\Controllers\Store\RefundController;
use Modules\FoodDelivery\Http\Controllers\Store\ReportsController;
use Modules\FoodDelivery\Http\Controllers\Store\StorePayoutInfoController;
use Modules\FoodDelivery\Http\Controllers\Store\TeamController;

Route::prefix('food-delivery/store')
    ->middleware(['web', 'food_delivery_addon'])
    ->group(function () {
        Route::get('/login', [AuthController::class, 'showLogin'])
            ->middleware('guest')
            ->name('food-delivery.store.login');
        Route::post('/login', [AuthController::class, 'login'])
            ->middleware('guest')
            ->name('food-delivery.store.login.submit');
        Route::get('/meta/languages', [AuthController::class, 'languages'])
            ->name('food-delivery.store.meta.languages');

        Route::middleware(['auth:sanctum', config('jetstream.auth_session'), 'food_delivery_store_portal'])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout'])->name('food-delivery.store.logout');
            Route::get('/dashboard', [DashboardController::class, 'index'])->name('food-delivery.store.dashboard');
            Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->name('food-delivery.store.dashboard.stats');
            Route::post('/dashboard/toggle-open', [DashboardController::class, 'toggleOpen'])->name('food-delivery.store.dashboard.toggle-open');

            Route::get('/reports', [ReportsController::class, 'index'])->name('food-delivery.store.reports.index');
            Route::get('/reports/data', [ReportsController::class, 'data'])->name('food-delivery.store.reports.data');
            Route::get('/reports/payout-history', [ReportsController::class, 'payoutHistory'])->name('food-delivery.store.reports.payout-history');
            Route::get('/reports/earnings-breakdown', [ReportsController::class, 'earningsBreakdown'])->name('food-delivery.store.reports.earnings-breakdown');

            Route::post('/notifications/clear', [NotificationController::class, 'clearAll'])->name('food-delivery.store.notifications.clear');
            Route::delete('/notifications/{notificationId}', [NotificationController::class, 'destroy'])->name('food-delivery.store.notifications.destroy');
            Route::get('/firebase/token', [NotificationController::class, 'firebaseToken'])->name('food-delivery.store.firebase.token');

            Route::get('/branches', [BranchController::class, 'index'])->name('food-delivery.store.branches');
            Route::post('/branches/switch', [BranchController::class, 'switchBranch'])->name('food-delivery.store.branches.switch');

            Route::get('/menu', [MenuController::class, 'index'])->name('food-delivery.store.menu.index');
            Route::get('/menu/list', [MenuController::class, 'list'])->name('food-delivery.store.menu.list');

            Route::prefix('menu/import')->group(function () {
                Route::get('/', [MenuImportController::class, 'page'])->name('food-delivery.store.menu.import');
                Route::get('/template', [MenuImportController::class, 'template'])->name('food-delivery.store.menu.import.template');
                Route::get('/export', [MenuImportController::class, 'export'])->name('food-delivery.store.menu.import.export');
                Route::get('/batches', [MenuImportController::class, 'history'])->name('food-delivery.store.menu.import.batches');
                Route::post('/', [MenuImportController::class, 'start'])->middleware('throttle:20,1')->name('food-delivery.store.menu.import.run');
                Route::get('/batches/{id}', [MenuImportController::class, 'show'])->name('food-delivery.store.menu.import.batches.show');
                Route::post('/batches/{id}/confirm', [MenuImportController::class, 'confirm'])->middleware('throttle:20,1')->name('food-delivery.store.menu.import.batches.confirm');
                Route::get('/batches/{id}/report', [MenuImportController::class, 'report'])->name('food-delivery.store.menu.import.batches.report');
            });

            Route::prefix('menu/categories')->group(function () {
                Route::get('/create', [MenuCategoryController::class, 'create'])->name('food-delivery.store.menu.categories.create');
                Route::post('/store', [MenuCategoryController::class, 'store'])->name('food-delivery.store.menu.categories.store');
                Route::get('/edit/{id}', [MenuCategoryController::class, 'edit'])->name('food-delivery.store.menu.categories.edit');
                Route::post('/update/{id}', [MenuCategoryController::class, 'update'])->name('food-delivery.store.menu.categories.update');
                Route::delete('/delete/{id}', [MenuCategoryController::class, 'destroy'])->name('food-delivery.store.menu.categories.delete');
                Route::post('/update-status', [MenuCategoryController::class, 'updateStatus'])->name('food-delivery.store.menu.categories.updateStatus');
            });

            Route::prefix('menu/items')->group(function () {
                Route::get('/create', [MenuItemController::class, 'create'])->name('food-delivery.store.menu.items.create');
                Route::post('/store', [MenuItemController::class, 'store'])->name('food-delivery.store.menu.items.store');
                Route::get('/edit/{id}', [MenuItemController::class, 'edit'])->name('food-delivery.store.menu.items.edit');
                Route::post('/update/{id}', [MenuItemController::class, 'update'])->name('food-delivery.store.menu.items.update');
                Route::delete('/delete/{id}', [MenuItemController::class, 'destroy'])->name('food-delivery.store.menu.items.destroy');
                Route::post('/update-status', [MenuItemController::class, 'updateStatus'])->name('food-delivery.store.menu.items.updateStatus');
                Route::get('/{itemId}/customize', [MenuItemCustomizationController::class, 'edit'])->name('food-delivery.store.menu.items.customize');
                Route::post('/{itemId}/customize/sync', [MenuItemCustomizationController::class, 'sync'])->name('food-delivery.store.menu.items.customize.sync');
            });

            Route::get('/orders', [OrderController::class, 'index'])->name('food-delivery.store.orders.index');
            Route::get('/orders/list', [OrderController::class, 'list'])->name('food-delivery.store.orders.list');
            Route::get('/orders/export', [OrderController::class, 'export'])->name('food-delivery.store.orders.export');
            Route::post('/orders/process-expired', [OrderController::class, 'processExpired'])->name('food-delivery.store.orders.process-expired');
            Route::get('/orders/{orderId}', [OrderController::class, 'show'])->name('food-delivery.store.orders.show');
            Route::post('/orders/{orderId}/accept', [OrderController::class, 'accept'])->name('food-delivery.store.orders.accept');
            Route::post('/orders/{orderId}/reject', [OrderController::class, 'reject'])->name('food-delivery.store.orders.reject');
            Route::post('/orders/{orderId}/preparing', [OrderController::class, 'preparing'])->name('food-delivery.store.orders.preparing');
            Route::post('/orders/{orderId}/ready', [OrderController::class, 'ready'])->name('food-delivery.store.orders.ready');
            Route::post('/orders/{orderId}/complete', [OrderController::class, 'complete'])->name('food-delivery.store.orders.complete');

            Route::prefix('pos')->group(function () {
                Route::get('/', [PosController::class, 'index'])->name('food-delivery.store.pos.index');
                Route::get('/catalog', [PosController::class, 'catalog'])->name('food-delivery.store.pos.catalog');
                Route::post('/quote', [PosController::class, 'quote'])->name('food-delivery.store.pos.quote');
                Route::post('/orders', [PosController::class, 'storeOrder'])->name('food-delivery.store.pos.orders.store');
                Route::get('/orders/{orderId}/receipt', [PosController::class, 'receipt'])->name('food-delivery.store.pos.receipt');
            });

            Route::get('/profile', [ProfileController::class, 'edit'])->name('food-delivery.store.profile');
            Route::post('/profile', [ProfileController::class, 'update'])->name('food-delivery.store.profile.update');

            Route::get('/payout-info', [StorePayoutInfoController::class, 'show'])->name('food-delivery.store.payout-info.show');
            Route::post('/payout-info', [StorePayoutInfoController::class, 'update'])->name('food-delivery.store.payout-info.update');

            Route::prefix('promo-codes')->group(function () {
                Route::get('/', [PromoCodeController::class, 'index'])->name('food-delivery.store.promo-codes.index');
                Route::get('/list', [PromoCodeController::class, 'list'])->name('food-delivery.store.promo-codes.list');
                Route::get('/create', [PromoCodeController::class, 'create'])->name('food-delivery.store.promo-codes.create');
                Route::post('/store', [PromoCodeController::class, 'store'])->name('food-delivery.store.promo-codes.store');
                Route::get('/edit/{id}', [PromoCodeController::class, 'edit'])->name('food-delivery.store.promo-codes.edit');
                Route::post('/update/{id}', [PromoCodeController::class, 'update'])->name('food-delivery.store.promo-codes.update');
                Route::delete('/delete/{id}', [PromoCodeController::class, 'destroy'])->name('food-delivery.store.promo-codes.delete');
                Route::post('/update-status', [PromoCodeController::class, 'updateStatus'])->name('food-delivery.store.promo-codes.updateStatus');
                Route::get('/store-menu', [PromoCodeController::class, 'storeMenu'])->name('food-delivery.store.promo-codes.storeMenu');
                Route::get('/{id}/usages', [PromoCodeController::class, 'usages'])->name('food-delivery.store.promo-codes.usages');
            });

            Route::prefix('offers')->group(function () {
                Route::get('/', [OfferController::class, 'index'])->name('food-delivery.store.offers.index');
                Route::get('/list', [OfferController::class, 'list'])->name('food-delivery.store.offers.list');
                Route::get('/create', [OfferController::class, 'create'])->name('food-delivery.store.offers.create');
                Route::post('/store', [OfferController::class, 'store'])->name('food-delivery.store.offers.store');
                Route::get('/edit/{id}', [OfferController::class, 'edit'])->name('food-delivery.store.offers.edit');
                Route::post('/update/{id}', [OfferController::class, 'update'])->name('food-delivery.store.offers.update');
                Route::delete('/delete/{id}', [OfferController::class, 'destroy'])->name('food-delivery.store.offers.delete');
                Route::post('/update-status', [OfferController::class, 'updateStatus'])->name('food-delivery.store.offers.updateStatus');
            });

            Route::get('/refunds', [RefundController::class, 'index'])->name('food-delivery.store.refunds.index');
            Route::get('/refunds/list', [RefundController::class, 'list'])->name('food-delivery.store.refunds.list');

            Route::get('/documents', [DocumentHubController::class, 'index'])->name('food-delivery.store.documents');
            Route::get('/documents/owner', [OwnerDocumentController::class, 'index'])->name('food-delivery.store.documents.owner');
            Route::get('/documents/owner/upload/{documentId}', [OwnerDocumentController::class, 'uploadPage'])->name('food-delivery.store.documents.owner.upload');
            Route::post('/documents/owner/upload/{documentId}', [OwnerDocumentController::class, 'uploadStore'])->name('food-delivery.store.documents.owner.upload.store');
            Route::get('/documents/branch', [BranchDocumentController::class, 'index'])->name('food-delivery.store.documents.branch');
            Route::get('/documents/branch/upload/{documentId}', [BranchDocumentController::class, 'uploadPage'])->name('food-delivery.store.documents.branch.upload');
            Route::post('/documents/branch/upload/{documentId}', [BranchDocumentController::class, 'uploadStore'])->name('food-delivery.store.documents.branch.upload.store');

            Route::get('/team', [TeamController::class, 'index'])->name('food-delivery.store.team.index');
            Route::get('/team/list', [TeamController::class, 'list'])->name('food-delivery.store.team.list');
            Route::get('/team/meta', [TeamController::class, 'meta'])->name('food-delivery.store.team.meta');
            Route::post('/team/store', [TeamController::class, 'store'])->name('food-delivery.store.team.store');
            Route::post('/team/update/{id}', [TeamController::class, 'update'])->name('food-delivery.store.team.update');
            Route::post('/team/deactivate/{id}', [TeamController::class, 'deactivate'])->name('food-delivery.store.team.deactivate');
        });
    });
