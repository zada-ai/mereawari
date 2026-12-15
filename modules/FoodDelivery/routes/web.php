<?php

use Illuminate\Support\Facades\Route;
use Modules\FoodDelivery\Http\Controllers\Admin\StoreMenuImportController;
use Modules\FoodDelivery\Http\Controllers\Admin\BannerController;
use Modules\FoodDelivery\Http\Controllers\Admin\CodSettlementController;
use Modules\FoodDelivery\Http\Controllers\Admin\CuisineController;
use Modules\FoodDelivery\Http\Controllers\Admin\PromoCodeController;
use Modules\FoodDelivery\Http\Controllers\Admin\DashboardController;
use Modules\FoodDelivery\Http\Controllers\Admin\FoodCancellationPolicyController;
use Modules\FoodDelivery\Http\Controllers\Admin\FoodOrderController;
use Modules\FoodDelivery\Http\Controllers\Admin\FoodRefundRequestController;
use Modules\FoodDelivery\Http\Controllers\Admin\FoodSettingsController;
use Modules\FoodDelivery\Http\Controllers\Admin\MenuCategoryController;
use Modules\FoodDelivery\Http\Controllers\Admin\MenuItemController;
use Modules\FoodDelivery\Http\Controllers\Admin\MenuItemCustomizationController;
use Modules\FoodDelivery\Http\Controllers\Admin\ReportsController;
use Modules\FoodDelivery\Http\Controllers\Admin\StoreBranchDocumentController;
use Modules\FoodDelivery\Http\Controllers\Admin\StoreController;
use Modules\FoodDelivery\Http\Controllers\Admin\StoreMenuController;
use Modules\FoodDelivery\Http\Controllers\Admin\StoreNeededDocumentController;
use Modules\FoodDelivery\Http\Controllers\Admin\StorePayoutController;
use Modules\FoodDelivery\Http\Controllers\Admin\StorePayoutMethodController;
use Modules\FoodDelivery\Http\Controllers\Admin\StoreOwnerController;
use Modules\FoodDelivery\Http\Controllers\Admin\StoreOwnerDocumentController;
use Modules\FoodDelivery\Http\Controllers\Admin\StoreOwnerNeededDocumentController;
use Modules\FoodDelivery\Http\Controllers\Admin\StoreOwnerStaffController;

Route::prefix('food-delivery')
    ->middleware(['web', 'auth:sanctum', config('jetstream.auth_session'), 'food_admin'])
    ->group(function () {
        // Settings stay reachable when the addon is off so admins can re-enable it.
        Route::prefix('admin')->group(function () {
            Route::get('/settings', [FoodSettingsController::class, 'index'])
                ->name('food-delivery.admin.settings');
            Route::post('/settings', [FoodSettingsController::class, 'update'])
                ->name('food-delivery.admin.settings.update');
            Route::post('/settings/zones/{zone}/enable-delivery', [FoodSettingsController::class, 'enableZoneDelivery'])
                ->name('food-delivery.admin.settings.enableZoneDelivery');
        });
    });

Route::prefix('food-delivery')
    ->middleware(['web', 'auth:sanctum', config('jetstream.auth_session'), 'food_delivery_addon', 'food_admin'])
    ->group(function () {
        Route::prefix('admin')->group(function () {
            Route::get('/dashboard', [DashboardController::class, 'index'])
                ->name('food-delivery.admin.dashboard');
            Route::get('/dashboard/stats', [DashboardController::class, 'stats'])
                ->name('food-delivery.admin.dashboard.stats');

            Route::prefix('reports')->group(function () {
                Route::get('/', [ReportsController::class, 'index'])->name('food-delivery.admin.reports.index');
                Route::get('/data', [ReportsController::class, 'data'])->name('food-delivery.admin.reports.data');
                Route::post('/export', [ReportsController::class, 'export'])->name('food-delivery.admin.reports.export');
            });

            Route::prefix('banners')->group(function () {
                Route::get('/', [BannerController::class, 'index'])->name('food-delivery.admin.banners.index');
                Route::get('/list', [BannerController::class, 'list'])->name('food-delivery.admin.banners.list');
                Route::get('/create', [BannerController::class, 'create'])->name('food-delivery.admin.banners.create');
                Route::post('/store', [BannerController::class, 'store'])->name('food-delivery.admin.banners.store');
                Route::get('/edit/{id}', [BannerController::class, 'edit'])->name('food-delivery.admin.banners.edit');
                Route::post('/update/{id}', [BannerController::class, 'update'])->name('food-delivery.admin.banners.update');
                Route::delete('/delete/{id}', [BannerController::class, 'destroy'])->name('food-delivery.admin.banners.delete');
                Route::post('/update-status', [BannerController::class, 'updateStatus'])->name('food-delivery.admin.banners.updateStatus');
            });

            Route::prefix('promo-codes')->group(function () {
                Route::get('/', [PromoCodeController::class, 'index'])->name('food-delivery.admin.promo-codes.index');
                Route::get('/list', [PromoCodeController::class, 'list'])->name('food-delivery.admin.promo-codes.list');
                Route::get('/create', [PromoCodeController::class, 'create'])->name('food-delivery.admin.promo-codes.create');
                Route::post('/store', [PromoCodeController::class, 'store'])->name('food-delivery.admin.promo-codes.store');
                Route::get('/edit/{id}', [PromoCodeController::class, 'edit'])->name('food-delivery.admin.promo-codes.edit');
                Route::post('/update/{id}', [PromoCodeController::class, 'update'])->name('food-delivery.admin.promo-codes.update');
                Route::delete('/delete/{id}', [PromoCodeController::class, 'destroy'])->name('food-delivery.admin.promo-codes.delete');
                Route::post('/update-status', [PromoCodeController::class, 'updateStatus'])->name('food-delivery.admin.promo-codes.updateStatus');
                // AJAX: load items + categories for a store (used by the Vue item picker).
                Route::get('/store-menu/{storeId}', [PromoCodeController::class, 'storeMenu'])->name('food-delivery.admin.promo-codes.storeMenu');
            });

            Route::prefix('refund-requests')->group(function () {
                Route::get('/', [FoodRefundRequestController::class, 'index'])->name('food-delivery.admin.refund-requests.index');
                Route::get('/list', [FoodRefundRequestController::class, 'list'])->name('food-delivery.admin.refund-requests.list');
                Route::post('/{id}/approve', [FoodRefundRequestController::class, 'approve'])->name('food-delivery.admin.refund-requests.approve');
                Route::post('/{id}/decline', [FoodRefundRequestController::class, 'decline'])->name('food-delivery.admin.refund-requests.decline');
            });

            Route::prefix('cancellation-policies')->group(function () {
                Route::get('/', [FoodCancellationPolicyController::class, 'index'])->name('food-delivery.admin.cancellation-policies.index');
                Route::post('/update', [FoodCancellationPolicyController::class, 'updatePolicy'])->name('food-delivery.admin.cancellation-policies.update');
                Route::post('/fee-rules/{id}', [FoodCancellationPolicyController::class, 'updateFeeRule'])->name('food-delivery.admin.cancellation-policies.fee-rules.update');
                Route::post('/reasons/{id}', [FoodCancellationPolicyController::class, 'updateReason'])->name('food-delivery.admin.cancellation-policies.reasons.update');
            });

            Route::prefix('orders')->group(function () {
                Route::get('/', [FoodOrderController::class, 'index'])->name('food-delivery.admin.orders.index');
                Route::get('/list', [FoodOrderController::class, 'list'])->name('food-delivery.admin.orders.list');
                Route::get('/eligible-drivers', [FoodOrderController::class, 'eligibleDrivers'])->name('food-delivery.admin.orders.eligible-drivers');
                Route::get('/sales-report.csv', [FoodOrderController::class, 'salesReportCsv'])->name('food-delivery.admin.orders.sales-report');
                Route::get('/view/{id}', [FoodOrderController::class, 'viewDetails'])->name('food-delivery.admin.orders.view');
                Route::get('/download-invoice/{id}', [FoodOrderController::class, 'downloadInvoice'])->name('food-delivery.admin.orders.download-invoice');
                Route::get('/{id}', [FoodOrderController::class, 'show'])->name('food-delivery.admin.orders.show');
                Route::post('/{id}/accept', [FoodOrderController::class, 'accept'])->name('food-delivery.admin.orders.accept');
                Route::post('/{id}/mark-preparing', [FoodOrderController::class, 'markPreparing'])->name('food-delivery.admin.orders.mark-preparing');
                Route::post('/{id}/mark-ready', [FoodOrderController::class, 'markReady'])->name('food-delivery.admin.orders.mark-ready');
                Route::post('/{id}/assign-driver', [FoodOrderController::class, 'assignDriver'])->name('food-delivery.admin.orders.assign-driver');
                Route::post('/{id}/unassign-driver', [FoodOrderController::class, 'unassignDriver'])->name('food-delivery.admin.orders.unassign-driver');
                Route::post('/{id}/redispatch', [FoodOrderController::class, 'redispatch'])->name('food-delivery.admin.orders.redispatch');
                Route::post('/{id}/cancel', [FoodOrderController::class, 'cancel'])->name('food-delivery.admin.orders.cancel');
            });

            Route::prefix('payouts')->group(function () {
                Route::get('/', [StorePayoutController::class, 'index'])->name('food-delivery.admin.payouts.index');
                Route::get('/list', [StorePayoutController::class, 'list'])->name('food-delivery.admin.payouts.list');
                Route::get('/stores', [StorePayoutController::class, 'storeOptions'])->name('food-delivery.admin.payouts.stores');
                Route::post('/create-batch', [StorePayoutController::class, 'createBatch'])->name('food-delivery.admin.payouts.create-batch');
                Route::get('/{id}', [StorePayoutController::class, 'show'])->name('food-delivery.admin.payouts.show');
                Route::post('/{id}/mark-paid', [StorePayoutController::class, 'markPaid'])->name('food-delivery.admin.payouts.mark-paid');
                Route::post('/{id}/cancel', [StorePayoutController::class, 'cancel'])->name('food-delivery.admin.payouts.cancel');
            });

            Route::prefix('cod-settlements')->group(function () {
                Route::get('/', [CodSettlementController::class, 'index'])->name('food-delivery.admin.cod-settlements.index');
                Route::get('/dashboard', [CodSettlementController::class, 'dashboard'])->name('food-delivery.admin.cod-settlements.dashboard');
                Route::get('/drivers', [CodSettlementController::class, 'drivers'])->name('food-delivery.admin.cod-settlements.drivers');
                Route::get('/drivers/{id}', [CodSettlementController::class, 'driverShow'])->name('food-delivery.admin.cod-settlements.drivers.show');
                Route::get('/settlements', [CodSettlementController::class, 'settlements'])->name('food-delivery.admin.cod-settlements.settlements');
                Route::post('/settlements/{id}/approve', [CodSettlementController::class, 'approve'])->name('food-delivery.admin.cod-settlements.approve');
                Route::post('/settlements/{id}/reject', [CodSettlementController::class, 'reject'])->name('food-delivery.admin.cod-settlements.reject');
                Route::post('/mark-paid', [CodSettlementController::class, 'markPaid'])->name('food-delivery.admin.cod-settlements.mark-paid');
                Route::post('/adjust', [CodSettlementController::class, 'adjust'])->name('food-delivery.admin.cod-settlements.adjust');
                Route::post('/wallet-offset', [CodSettlementController::class, 'walletOffset'])->name('food-delivery.admin.cod-settlements.wallet-offset');
                Route::get('/reports', [CodSettlementController::class, 'reports'])->name('food-delivery.admin.cod-settlements.reports');
            });

            Route::prefix('payout-methods')->group(function () {
                Route::get('/', [StorePayoutMethodController::class, 'index'])->name('food-delivery.admin.payout-methods.index');
                Route::get('/list', [StorePayoutMethodController::class, 'list'])->name('food-delivery.admin.payout-methods.list');
                Route::get('/create', [StorePayoutMethodController::class, 'create'])->name('food-delivery.admin.payout-methods.create');
                Route::post('/store', [StorePayoutMethodController::class, 'store'])->name('food-delivery.admin.payout-methods.store');
                Route::get('/edit/{id}', [StorePayoutMethodController::class, 'edit'])->name('food-delivery.admin.payout-methods.edit');
                Route::post('/update/{id}', [StorePayoutMethodController::class, 'update'])->name('food-delivery.admin.payout-methods.update');
                Route::delete('/delete/{id}', [StorePayoutMethodController::class, 'destroy'])->name('food-delivery.admin.payout-methods.delete');
                Route::post('/update-status', [StorePayoutMethodController::class, 'updateStatus'])->name('food-delivery.admin.payout-methods.updateStatus');
            });

            Route::prefix('cuisines')->group(function () {
                Route::get('/', [CuisineController::class, 'index'])->name('food-delivery.admin.cuisines.index');
                Route::get('/list', [CuisineController::class, 'list'])->name('food-delivery.admin.cuisines.list');
                Route::get('/create', [CuisineController::class, 'create'])->name('food-delivery.admin.cuisines.create');
                Route::post('/store', [CuisineController::class, 'store'])->name('food-delivery.admin.cuisines.store');
                Route::get('/edit/{id}', [CuisineController::class, 'edit'])->name('food-delivery.admin.cuisines.edit');
                Route::post('/update/{id}', [CuisineController::class, 'update'])->name('food-delivery.admin.cuisines.update');
                Route::delete('/delete/{id}', [CuisineController::class, 'destroy'])->name('food-delivery.admin.cuisines.delete');
                Route::post('/update-status', [CuisineController::class, 'updateStatus'])->name('food-delivery.admin.cuisines.updateStatus');
            });

            Route::prefix('store-owner-needed-documents')->group(function () {
                Route::get('/', [StoreOwnerNeededDocumentController::class, 'index'])->name('food-delivery.admin.store-owner-needed-documents.index');
                Route::get('/list', [StoreOwnerNeededDocumentController::class, 'list'])->name('food-delivery.admin.store-owner-needed-documents.list');
                Route::get('/create', [StoreOwnerNeededDocumentController::class, 'create'])->name('food-delivery.admin.store-owner-needed-documents.create');
                Route::post('/store', [StoreOwnerNeededDocumentController::class, 'store'])->name('food-delivery.admin.store-owner-needed-documents.store');
                Route::get('/edit/{id}', [StoreOwnerNeededDocumentController::class, 'edit'])->name('food-delivery.admin.store-owner-needed-documents.edit');
                Route::post('/update/{id}', [StoreOwnerNeededDocumentController::class, 'update'])->name('food-delivery.admin.store-owner-needed-documents.update');
                Route::delete('/delete/{id}', [StoreOwnerNeededDocumentController::class, 'destroy'])->name('food-delivery.admin.store-owner-needed-documents.delete');
                Route::post('/update-status', [StoreOwnerNeededDocumentController::class, 'updateStatus'])->name('food-delivery.admin.store-owner-needed-documents.updateStatus');
            });

            Route::prefix('store-needed-documents')->group(function () {
                Route::get('/', [StoreNeededDocumentController::class, 'index'])->name('food-delivery.admin.store-needed-documents.index');
                Route::get('/list', [StoreNeededDocumentController::class, 'list'])->name('food-delivery.admin.store-needed-documents.list');
                Route::get('/create', [StoreNeededDocumentController::class, 'create'])->name('food-delivery.admin.store-needed-documents.create');
                Route::post('/store', [StoreNeededDocumentController::class, 'store'])->name('food-delivery.admin.store-needed-documents.store');
                Route::get('/edit/{id}', [StoreNeededDocumentController::class, 'edit'])->name('food-delivery.admin.store-needed-documents.edit');
                Route::post('/update/{id}', [StoreNeededDocumentController::class, 'update'])->name('food-delivery.admin.store-needed-documents.update');
                Route::delete('/delete/{id}', [StoreNeededDocumentController::class, 'destroy'])->name('food-delivery.admin.store-needed-documents.delete');
                Route::post('/update-status', [StoreNeededDocumentController::class, 'updateStatus'])->name('food-delivery.admin.store-needed-documents.updateStatus');
            });

            Route::get('/pending-store-owners', [StoreOwnerController::class, 'pendingIndex'])
                ->name('food-delivery.admin.pending-store-owners.index');
            Route::get('/approved-store-owners', [StoreOwnerController::class, 'approvedIndex'])
                ->name('food-delivery.admin.approved-store-owners.index');

            Route::get('/pending-stores', [StoreController::class, 'pendingIndex'])
                ->name('food-delivery.admin.pending-stores.index');
            Route::get('/approved-stores', [StoreController::class, 'approvedIndex'])
                ->name('food-delivery.admin.approved-stores.index');

            Route::prefix('store-owners')->group(function () {
                Route::get('/', [StoreOwnerController::class, 'index'])->name('food-delivery.admin.store-owners.index');
                Route::get('/list', [StoreOwnerController::class, 'list'])->name('food-delivery.admin.store-owners.list');
                Route::get('/create', [StoreOwnerController::class, 'create'])->name('food-delivery.admin.store-owners.create');
                Route::post('/store', [StoreOwnerController::class, 'store'])->name('food-delivery.admin.store-owners.store');
                Route::get('/show/{id}', [StoreOwnerController::class, 'show'])->name('food-delivery.admin.store-owners.show');
                Route::get('/edit/{id}', [StoreOwnerController::class, 'edit'])->name('food-delivery.admin.store-owners.edit');
                Route::post('/update/{id}', [StoreOwnerController::class, 'update'])->name('food-delivery.admin.store-owners.update');
                Route::delete('/delete/{id}', [StoreOwnerController::class, 'destroy'])->name('food-delivery.admin.store-owners.delete');
                Route::post('/update-status', [StoreOwnerController::class, 'updateStatus'])->name('food-delivery.admin.store-owners.updateStatus');
                Route::get('/check-mobile/{mobile}/{userId?}', [StoreOwnerController::class, 'checkMobile'])->name('food-delivery.admin.store-owners.checkMobile');
                Route::get('/check-email/{email}/{userId?}', [StoreOwnerController::class, 'checkEmail'])->name('food-delivery.admin.store-owners.checkEmail');

                Route::get('/{id}/approve', [StoreOwnerController::class, 'tryApprove'])->name('food-delivery.admin.store-owners.approve');
                Route::get('/{id}/documents', [StoreOwnerDocumentController::class, 'documents'])->name('food-delivery.admin.store-owners.documents');
                Route::get('/{id}/documents/upload/{documentId}', [StoreOwnerDocumentController::class, 'documentUpload'])->name('food-delivery.admin.store-owners.documents.upload');
                Route::post('/{id}/documents/upload/{documentId}', [StoreOwnerDocumentController::class, 'documentUploadStore'])->name('food-delivery.admin.store-owners.documents.upload.store');
                Route::post('/{id}/documents/toggle/{documentId}/{status}', [StoreOwnerDocumentController::class, 'documentToggle'])->name('food-delivery.admin.store-owners.documents.toggle');

                Route::get('/{ownerId}/staff', [StoreOwnerStaffController::class, 'index'])->name('food-delivery.admin.store-owners.staff.index');
                Route::get('/{ownerId}/staff/list', [StoreOwnerStaffController::class, 'list'])->name('food-delivery.admin.store-owners.staff.list');
                Route::get('/{ownerId}/staff/meta', [StoreOwnerStaffController::class, 'meta'])->name('food-delivery.admin.store-owners.staff.meta');
                Route::post('/{ownerId}/staff/store', [StoreOwnerStaffController::class, 'store'])->name('food-delivery.admin.store-owners.staff.store');
                Route::post('/{ownerId}/staff/update/{staffId}', [StoreOwnerStaffController::class, 'update'])->name('food-delivery.admin.store-owners.staff.update');
                Route::post('/{ownerId}/staff/deactivate/{staffId}', [StoreOwnerStaffController::class, 'deactivate'])->name('food-delivery.admin.store-owners.staff.deactivate');
            });

            Route::prefix('stores')->group(function () {
                Route::get('/', [StoreController::class, 'index'])->name('food-delivery.admin.stores.index');
                Route::get('/list', [StoreController::class, 'list'])->name('food-delivery.admin.stores.list');
                Route::get('/zones', [StoreController::class, 'zones'])->name('food-delivery.admin.stores.zones');
                Route::get('/create', [StoreController::class, 'create'])->name('food-delivery.admin.stores.create');
                Route::post('/store', [StoreController::class, 'store'])->name('food-delivery.admin.stores.store');
                Route::get('/edit/{id}', [StoreController::class, 'edit'])->name('food-delivery.admin.stores.edit');
                Route::post('/update/{id}', [StoreController::class, 'update'])->name('food-delivery.admin.stores.update');
                Route::delete('/delete/{id}', [StoreController::class, 'destroy'])->name('food-delivery.admin.stores.delete');
                Route::post('/update-status', [StoreController::class, 'updateStatus'])->name('food-delivery.admin.stores.updateStatus');

                Route::get('/{storeId}/menu', [StoreMenuController::class, 'index'])->name('food-delivery.admin.stores.menu.index');
                Route::get('/{storeId}/menu/list', [StoreMenuController::class, 'list'])->name('food-delivery.admin.stores.menu.list');

                Route::prefix('{storeId}/menu/import')->group(function () {
                    Route::get('/', [StoreMenuImportController::class, 'page'])->name('food-delivery.admin.stores.menu.import');
                    Route::get('/template', [StoreMenuImportController::class, 'template'])->name('food-delivery.admin.stores.menu.import.template');
                    Route::get('/export', [StoreMenuImportController::class, 'export'])->name('food-delivery.admin.stores.menu.import.export');
                    Route::get('/batches', [StoreMenuImportController::class, 'history'])->name('food-delivery.admin.stores.menu.import.batches');
                    Route::post('/', [StoreMenuImportController::class, 'start'])->middleware('throttle:20,1')->name('food-delivery.admin.stores.menu.import.run');
                    Route::get('/batches/{id}', [StoreMenuImportController::class, 'show'])->name('food-delivery.admin.stores.menu.import.batches.show');
                    Route::post('/batches/{id}/confirm', [StoreMenuImportController::class, 'confirm'])->middleware('throttle:20,1')->name('food-delivery.admin.stores.menu.import.batches.confirm');
                    Route::get('/batches/{id}/report', [StoreMenuImportController::class, 'report'])->name('food-delivery.admin.stores.menu.import.batches.report');
                });

                Route::prefix('{storeId}/menu/categories')->group(function () {
                    Route::get('/create', [MenuCategoryController::class, 'create'])->name('food-delivery.admin.stores.menu.categories.create');
                    Route::post('/store', [MenuCategoryController::class, 'store'])->name('food-delivery.admin.stores.menu.categories.store');
                    Route::get('/edit/{id}', [MenuCategoryController::class, 'edit'])->name('food-delivery.admin.stores.menu.categories.edit');
                    Route::post('/update/{id}', [MenuCategoryController::class, 'update'])->name('food-delivery.admin.stores.menu.categories.update');
                    Route::delete('/delete/{id}', [MenuCategoryController::class, 'destroy'])->name('food-delivery.admin.stores.menu.categories.delete');
                    Route::post('/update-status', [MenuCategoryController::class, 'updateStatus'])->name('food-delivery.admin.stores.menu.categories.updateStatus');
                });

                Route::prefix('{storeId}/menu/items')->group(function () {
                    Route::get('/create', [MenuItemController::class, 'create'])->name('food-delivery.admin.stores.menu.items.create');
                    Route::post('/store', [MenuItemController::class, 'store'])->name('food-delivery.admin.stores.menu.items.store');
                    Route::get('/edit/{id}', [MenuItemController::class, 'edit'])->name('food-delivery.admin.stores.menu.items.edit');
                    Route::post('/update/{id}', [MenuItemController::class, 'update'])->name('food-delivery.admin.stores.menu.items.update');
                    Route::delete('/delete/{id}', [MenuItemController::class, 'destroy'])->name('food-delivery.admin.stores.menu.items.delete');
                    Route::post('/update-status', [MenuItemController::class, 'updateStatus'])->name('food-delivery.admin.stores.menu.items.updateStatus');
                    Route::get('/{itemId}/customize', [MenuItemCustomizationController::class, 'edit'])->name('food-delivery.admin.stores.menu.items.customize');
                    Route::post('/{itemId}/customize/sync', [MenuItemCustomizationController::class, 'sync'])->name('food-delivery.admin.stores.menu.items.customize.sync');
                });

                Route::get('/{id}/approve', [StoreController::class, 'tryApprove'])->name('food-delivery.admin.stores.approve');
                Route::get('/{id}/documents', [StoreBranchDocumentController::class, 'documents'])->name('food-delivery.admin.stores.documents');
                Route::get('/{id}/documents/upload/{documentId}', [StoreBranchDocumentController::class, 'documentUpload'])->name('food-delivery.admin.stores.documents.upload');
                Route::post('/{id}/documents/upload/{documentId}', [StoreBranchDocumentController::class, 'documentUploadStore'])->name('food-delivery.admin.stores.documents.upload.store');
                Route::post('/{id}/documents/toggle/{documentId}/{status}', [StoreBranchDocumentController::class, 'documentToggle'])->name('food-delivery.admin.stores.documents.toggle');
            });
        });
    });
