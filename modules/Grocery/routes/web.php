<?php

use Illuminate\Support\Facades\Route;
use Modules\Grocery\Http\Controllers\Admin\StoreCatalogImportController;
use Modules\Grocery\Http\Controllers\Admin\CancellationPolicyController;
use Modules\Grocery\Http\Controllers\Admin\DashboardController;
use Modules\Grocery\Http\Controllers\Admin\GroceryBannerController;
use Modules\Grocery\Http\Controllers\Admin\GroceryCategoryController;
use Modules\Grocery\Http\Controllers\Admin\GroceryOrderController;
use Modules\Grocery\Http\Controllers\Admin\GroceryProductController;
use Modules\Grocery\Http\Controllers\Admin\GroceryPromoCodeController;
use Modules\Grocery\Http\Controllers\Admin\GroceryRefundRequestController;
use Modules\Grocery\Http\Controllers\Admin\GrocerySettingsController;
use Modules\Grocery\Http\Controllers\Admin\GroceryStoreOfferController;
use Modules\Grocery\Http\Controllers\Admin\GroceryStorePayoutController;
use Modules\Grocery\Http\Controllers\Admin\GroceryStoreTagController;
use Modules\Grocery\Http\Controllers\Admin\ReportsController;
use Modules\Grocery\Http\Controllers\Admin\StoreBranchDocumentController;
use Modules\Grocery\Http\Controllers\Admin\StoreCatalogController;
use Modules\Grocery\Http\Controllers\Admin\StoreController;
use Modules\Grocery\Http\Controllers\Admin\StoreNeededDocumentController;
use Modules\Grocery\Http\Controllers\Admin\StoreOwnerController;
use Modules\Grocery\Http\Controllers\Admin\StoreOwnerDocumentController;
use Modules\Grocery\Http\Controllers\Admin\StoreOwnerNeededDocumentController;
use Modules\Grocery\Http\Controllers\Admin\StoreOwnerStaffController;

Route::prefix('grocery-delivery')
    ->middleware(['web', 'auth:sanctum', config('jetstream.auth_session'), 'grocery_admin'])
    ->group(function () {
        // Settings stay reachable when the addon is off so admins can re-enable it.
        Route::prefix('admin')->group(function () {
            Route::get('/settings', [GrocerySettingsController::class, 'index'])->name('grocery-delivery.admin.settings');
            Route::post('/settings', [GrocerySettingsController::class, 'update'])->name('grocery-delivery.admin.settings.update');
            Route::post('/settings/zones/{zone}/enable-delivery', [GrocerySettingsController::class, 'enableZoneDelivery'])->name('grocery-delivery.admin.settings.enableZoneDelivery');
        });
    });

Route::prefix('grocery-delivery')
    ->middleware(['web', 'auth:sanctum', config('jetstream.auth_session'), 'grocery_addon', 'grocery_admin'])
    ->group(function () {
        Route::prefix('admin')->group(function () {
            Route::get('/dashboard', [DashboardController::class, 'index'])->name('grocery-delivery.admin.dashboard');
            Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->name('grocery-delivery.admin.dashboard.stats');

            Route::prefix('reports')->group(function () {
                Route::get('/', [ReportsController::class, 'index'])->name('grocery-delivery.admin.reports.index');
                Route::get('/data', [ReportsController::class, 'data'])->name('grocery-delivery.admin.reports.data');
                Route::post('/export', [ReportsController::class, 'export'])->name('grocery-delivery.admin.reports.export');
            });

            Route::prefix('orders')->group(function () {
                Route::get('/', [GroceryOrderController::class, 'index'])->name('grocery-delivery.admin.orders.index');
                Route::get('/list', [GroceryOrderController::class, 'list'])->name('grocery-delivery.admin.orders.list');
                Route::get('/eligible-drivers', [GroceryOrderController::class, 'eligibleDrivers'])->name('grocery-delivery.admin.orders.eligible-drivers');
                Route::get('/view/{id}', [GroceryOrderController::class, 'viewDetails'])->name('grocery-delivery.admin.orders.view');
                Route::post('/{id}/accept', [GroceryOrderController::class, 'accept'])->name('grocery-delivery.admin.orders.accept');
                Route::post('/{id}/mark-picking', [GroceryOrderController::class, 'markPicking'])->name('grocery-delivery.admin.orders.mark-picking');
                Route::post('/{id}/mark-packed', [GroceryOrderController::class, 'markPacked'])->name('grocery-delivery.admin.orders.mark-packed');
                Route::post('/{id}/mark-ready', [GroceryOrderController::class, 'markReady'])->name('grocery-delivery.admin.orders.mark-ready');
                Route::post('/{id}/assign-driver', [GroceryOrderController::class, 'assignDriver'])->name('grocery-delivery.admin.orders.assign-driver');
                Route::post('/{id}/unassign-driver', [GroceryOrderController::class, 'unassignDriver'])->name('grocery-delivery.admin.orders.unassign-driver');
                Route::post('/{id}/redispatch', [GroceryOrderController::class, 'redispatch'])->name('grocery-delivery.admin.orders.redispatch');
                Route::post('/{id}/cancel', [GroceryOrderController::class, 'cancel'])->name('grocery-delivery.admin.orders.cancel');
                Route::get('/download-invoice/{id}', [GroceryOrderController::class, 'downloadInvoice'])->name('grocery-delivery.admin.orders.download-invoice');
            });

            Route::prefix('refund-requests')->group(function () {
                Route::get('/', [GroceryRefundRequestController::class, 'index'])->name('grocery-delivery.admin.refund-requests.index');
                Route::get('/list', [GroceryRefundRequestController::class, 'list'])->name('grocery-delivery.admin.refund-requests.list');
                Route::post('/{id}/approve', [GroceryRefundRequestController::class, 'approve'])->name('grocery-delivery.admin.refund-requests.approve');
                Route::post('/{id}/decline', [GroceryRefundRequestController::class, 'decline'])->name('grocery-delivery.admin.refund-requests.decline');
            });

            Route::prefix('payouts')->group(function () {
                Route::get('/', [GroceryStorePayoutController::class, 'index'])->name('grocery-delivery.admin.payouts.index');
                Route::get('/list', [GroceryStorePayoutController::class, 'list'])->name('grocery-delivery.admin.payouts.list');
                Route::get('/stores', [GroceryStorePayoutController::class, 'storeOptions'])->name('grocery-delivery.admin.payouts.stores');
                Route::post('/create-batch', [GroceryStorePayoutController::class, 'createBatch'])->name('grocery-delivery.admin.payouts.create-batch');
                Route::get('/{id}', [GroceryStorePayoutController::class, 'show'])->name('grocery-delivery.admin.payouts.show');
                Route::post('/{id}/mark-paid', [GroceryStorePayoutController::class, 'markPaid'])->name('grocery-delivery.admin.payouts.mark-paid');
                Route::post('/{id}/cancel', [GroceryStorePayoutController::class, 'cancel'])->name('grocery-delivery.admin.payouts.cancel');
            });

            Route::prefix('cancellation-policies')->group(function () {
                Route::get('/', [CancellationPolicyController::class, 'index'])->name('grocery-delivery.admin.cancellation-policies.index');
                Route::post('/fee-rules/{id}', [CancellationPolicyController::class, 'updateFeeRule'])->name('grocery-delivery.admin.cancellation-policies.fee-rules.update');
                Route::post('/reasons/{id}', [CancellationPolicyController::class, 'updateReason'])->name('grocery-delivery.admin.cancellation-policies.reasons.update');
                Route::post('/{id}', [CancellationPolicyController::class, 'update'])->name('grocery-delivery.admin.cancellation-policies.update');
            });

            Route::prefix('store-owner-needed-documents')->group(function () {
                Route::get('/', [StoreOwnerNeededDocumentController::class, 'index'])->name('grocery-delivery.admin.store-owner-needed-documents.index');
                Route::get('/list', [StoreOwnerNeededDocumentController::class, 'list'])->name('grocery-delivery.admin.store-owner-needed-documents.list');
                Route::post('/store', [StoreOwnerNeededDocumentController::class, 'store'])->name('grocery-delivery.admin.store-owner-needed-documents.store');
                Route::post('/update/{id}', [StoreOwnerNeededDocumentController::class, 'update'])->name('grocery-delivery.admin.store-owner-needed-documents.update');
                Route::post('/update-status', [StoreOwnerNeededDocumentController::class, 'updateStatus'])->name('grocery-delivery.admin.store-owner-needed-documents.updateStatus');
                Route::delete('/delete/{id}', [StoreOwnerNeededDocumentController::class, 'destroy'])->name('grocery-delivery.admin.store-owner-needed-documents.delete');
            });

            Route::prefix('store-needed-documents')->group(function () {
                Route::get('/', [StoreNeededDocumentController::class, 'index'])->name('grocery-delivery.admin.store-needed-documents.index');
                Route::get('/list', [StoreNeededDocumentController::class, 'list'])->name('grocery-delivery.admin.store-needed-documents.list');
                Route::post('/store', [StoreNeededDocumentController::class, 'store'])->name('grocery-delivery.admin.store-needed-documents.store');
                Route::post('/update/{id}', [StoreNeededDocumentController::class, 'update'])->name('grocery-delivery.admin.store-needed-documents.update');
                Route::post('/update-status', [StoreNeededDocumentController::class, 'updateStatus'])->name('grocery-delivery.admin.store-needed-documents.updateStatus');
                Route::delete('/delete/{id}', [StoreNeededDocumentController::class, 'destroy'])->name('grocery-delivery.admin.store-needed-documents.delete');
            });

            Route::get('/pending-store-owners', [StoreOwnerController::class, 'pendingIndex'])->name('grocery-delivery.admin.store-owners.pending');
            Route::get('/approved-store-owners', [StoreOwnerController::class, 'approvedIndex'])->name('grocery-delivery.admin.store-owners.approved');
            Route::get('/pending-stores', [StoreController::class, 'pendingIndex'])->name('grocery-delivery.admin.stores.pending');
            Route::get('/approved-stores', [StoreController::class, 'approvedIndex'])->name('grocery-delivery.admin.stores.approved');

            Route::prefix('store-owners')->group(function () {
                Route::get('/', [StoreOwnerController::class, 'index'])->name('grocery-delivery.admin.store-owners.index');
                Route::get('/list', [StoreOwnerController::class, 'list'])->name('grocery-delivery.admin.store-owners.list');
                Route::get('/create', [StoreOwnerController::class, 'create'])->name('grocery-delivery.admin.store-owners.create');
                Route::post('/store', [StoreOwnerController::class, 'store'])->name('grocery-delivery.admin.store-owners.store');
                Route::get('/edit/{id}', [StoreOwnerController::class, 'edit'])->name('grocery-delivery.admin.store-owners.edit');
                Route::post('/update/{id}', [StoreOwnerController::class, 'update'])->name('grocery-delivery.admin.store-owners.update');
                Route::get('/show/{id}', [StoreOwnerController::class, 'show'])->name('grocery-delivery.admin.store-owners.show');
                Route::get('/check-mobile/{mobile}/{userId?}', [StoreOwnerController::class, 'checkMobile'])->name('grocery-delivery.admin.store-owners.checkMobile');
                Route::get('/check-email/{email}/{userId?}', [StoreOwnerController::class, 'checkEmail'])->name('grocery-delivery.admin.store-owners.checkEmail');
                Route::post('/update-status', [StoreOwnerController::class, 'updateStatus'])->name('grocery-delivery.admin.store-owners.updateStatus');
                Route::delete('/delete/{id}', [StoreOwnerController::class, 'destroy'])->name('grocery-delivery.admin.store-owners.delete');

                Route::get('/{id}/documents', [StoreOwnerDocumentController::class, 'documents'])->name('grocery-delivery.admin.store-owners.documents');
                Route::get('/{id}/documents/upload/{documentId}', [StoreOwnerDocumentController::class, 'documentUpload'])->name('grocery-delivery.admin.store-owners.documents.upload');
                Route::post('/{id}/documents/upload/{documentId}', [StoreOwnerDocumentController::class, 'documentUploadStore'])->name('grocery-delivery.admin.store-owners.documents.upload.store');
                Route::post('/{id}/documents/toggle/{documentId}/{status}', [StoreOwnerDocumentController::class, 'documentToggle'])->name('grocery-delivery.admin.store-owners.documents.toggle');

                Route::get('/{ownerId}/staff', [StoreOwnerStaffController::class, 'index'])->name('grocery-delivery.admin.store-owners.staff.index');
                Route::get('/{ownerId}/staff/list', [StoreOwnerStaffController::class, 'list'])->name('grocery-delivery.admin.store-owners.staff.list');
                Route::get('/{ownerId}/staff/meta', [StoreOwnerStaffController::class, 'meta'])->name('grocery-delivery.admin.store-owners.staff.meta');
                Route::post('/{ownerId}/staff/store', [StoreOwnerStaffController::class, 'store'])->name('grocery-delivery.admin.store-owners.staff.store');
                Route::post('/{ownerId}/staff/update/{staffId}', [StoreOwnerStaffController::class, 'update'])->name('grocery-delivery.admin.store-owners.staff.update');
                Route::post('/{ownerId}/staff/deactivate/{staffId}', [StoreOwnerStaffController::class, 'deactivate'])->name('grocery-delivery.admin.store-owners.staff.deactivate');
            });

            Route::prefix('stores')->group(function () {
                Route::get('/', [StoreController::class, 'index'])->name('grocery-delivery.admin.stores.index');
                Route::get('/list', [StoreController::class, 'list'])->name('grocery-delivery.admin.stores.list');
                Route::get('/zones', [StoreController::class, 'zones'])->name('grocery-delivery.admin.stores.zones');
                Route::get('/create', [StoreController::class, 'create'])->name('grocery-delivery.admin.stores.create');
                Route::post('/store', [StoreController::class, 'store'])->name('grocery-delivery.admin.stores.store');
                Route::get('/edit/{id}', [StoreController::class, 'edit'])->name('grocery-delivery.admin.stores.edit');
                Route::post('/update/{id}', [StoreController::class, 'update'])->name('grocery-delivery.admin.stores.update');
                Route::post('/update-status', [StoreController::class, 'updateStatus'])->name('grocery-delivery.admin.stores.updateStatus');
                Route::delete('/delete/{id}', [StoreController::class, 'destroy'])->name('grocery-delivery.admin.stores.delete');

                Route::get('/{id}/documents', [StoreBranchDocumentController::class, 'documents'])->name('grocery-delivery.admin.stores.documents');
                Route::get('/{id}/documents/upload/{documentId}', [StoreBranchDocumentController::class, 'documentUpload'])->name('grocery-delivery.admin.stores.documents.upload');
                Route::post('/{id}/documents/upload/{documentId}', [StoreBranchDocumentController::class, 'documentUploadStore'])->name('grocery-delivery.admin.stores.documents.upload.store');
                Route::post('/{id}/documents/toggle/{documentId}/{status}', [StoreBranchDocumentController::class, 'documentToggle'])->name('grocery-delivery.admin.stores.documents.toggle');

                Route::prefix('{storeId}/catalog/import')->group(function () {
                    Route::get('/', [StoreCatalogImportController::class, 'page'])->name('grocery-delivery.admin.stores.catalog.import');
                    Route::get('/template', [StoreCatalogImportController::class, 'template'])->name('grocery-delivery.admin.stores.catalog.import.template');
                    Route::get('/export', [StoreCatalogImportController::class, 'export'])->name('grocery-delivery.admin.stores.catalog.import.export');
                    Route::get('/batches', [StoreCatalogImportController::class, 'history'])->name('grocery-delivery.admin.stores.catalog.import.batches');
                    Route::post('/', [StoreCatalogImportController::class, 'start'])->middleware('throttle:20,1')->name('grocery-delivery.admin.stores.catalog.import.run');
                    Route::get('/batches/{id}', [StoreCatalogImportController::class, 'show'])->name('grocery-delivery.admin.stores.catalog.import.batches.show');
                    Route::post('/batches/{id}/confirm', [StoreCatalogImportController::class, 'confirm'])->middleware('throttle:20,1')->name('grocery-delivery.admin.stores.catalog.import.batches.confirm');
                    Route::get('/batches/{id}/report', [StoreCatalogImportController::class, 'report'])->name('grocery-delivery.admin.stores.catalog.import.batches.report');
                });

                Route::prefix('{storeId}/catalog')->group(function () {
                    Route::get('/', [StoreCatalogController::class, 'index'])->name('grocery-delivery.admin.stores.catalog.index');
                    Route::get('/list', [StoreCatalogController::class, 'list'])->name('grocery-delivery.admin.stores.catalog.list');

                    Route::get('/categories/create', [GroceryCategoryController::class, 'create'])->name('grocery-delivery.admin.stores.catalog.categories.create');
                    Route::get('/categories/edit/{id}', [GroceryCategoryController::class, 'edit'])->name('grocery-delivery.admin.stores.catalog.categories.edit');
                    Route::post('/categories/store', [GroceryCategoryController::class, 'store'])->name('grocery-delivery.admin.stores.catalog.categories.store');
                    Route::post('/categories/update/{id}', [GroceryCategoryController::class, 'update'])->name('grocery-delivery.admin.stores.catalog.categories.update');
                    Route::post('/categories/update-status', [GroceryCategoryController::class, 'updateStatus'])->name('grocery-delivery.admin.stores.catalog.categories.updateStatus');
                    Route::delete('/categories/delete/{id}', [GroceryCategoryController::class, 'destroy'])->name('grocery-delivery.admin.stores.catalog.categories.delete');

                    Route::get('/products/create', [GroceryProductController::class, 'create'])->name('grocery-delivery.admin.stores.catalog.products.create');
                    Route::get('/products/edit/{id}', [GroceryProductController::class, 'edit'])->name('grocery-delivery.admin.stores.catalog.products.edit');
                    Route::post('/products/store', [GroceryProductController::class, 'store'])->name('grocery-delivery.admin.stores.catalog.products.store');
                    Route::post('/products/update/{id}', [GroceryProductController::class, 'update'])->name('grocery-delivery.admin.stores.catalog.products.update');
                    Route::post('/products/update-status', [GroceryProductController::class, 'updateStatus'])->name('grocery-delivery.admin.stores.catalog.products.updateStatus');
                    Route::delete('/products/delete/{id}', [GroceryProductController::class, 'destroy'])->name('grocery-delivery.admin.stores.catalog.products.delete');
                });
            });

            Route::prefix('promo-codes')->group(function () {
                Route::get('/', [GroceryPromoCodeController::class, 'index'])->name('grocery-delivery.admin.promo-codes.index');
                Route::get('/list', [GroceryPromoCodeController::class, 'list'])->name('grocery-delivery.admin.promo-codes.list');
                Route::get('/create', [GroceryPromoCodeController::class, 'create'])->name('grocery-delivery.admin.promo-codes.create');
                Route::post('/store', [GroceryPromoCodeController::class, 'store'])->name('grocery-delivery.admin.promo-codes.store');
                Route::get('/edit/{id}', [GroceryPromoCodeController::class, 'edit'])->name('grocery-delivery.admin.promo-codes.edit');
                Route::post('/update/{id}', [GroceryPromoCodeController::class, 'update'])->name('grocery-delivery.admin.promo-codes.update');
                Route::post('/update-status', [GroceryPromoCodeController::class, 'updateStatus'])->name('grocery-delivery.admin.promo-codes.updateStatus');
                Route::delete('/delete/{id}', [GroceryPromoCodeController::class, 'destroy'])->name('grocery-delivery.admin.promo-codes.delete');
                Route::get('/store-catalog/{storeId}', [GroceryPromoCodeController::class, 'storeCatalog'])->name('grocery-delivery.admin.promo-codes.store-catalog');
            });

            Route::prefix('store-offers')->group(function () {
                Route::get('/', [GroceryStoreOfferController::class, 'index'])->name('grocery-delivery.admin.store-offers.index');
                Route::get('/list', [GroceryStoreOfferController::class, 'list'])->name('grocery-delivery.admin.store-offers.list');
                Route::get('/create', [GroceryStoreOfferController::class, 'create'])->name('grocery-delivery.admin.store-offers.create');
                Route::post('/store', [GroceryStoreOfferController::class, 'store'])->name('grocery-delivery.admin.store-offers.store');
                Route::get('/edit/{id}', [GroceryStoreOfferController::class, 'edit'])->name('grocery-delivery.admin.store-offers.edit');
                Route::post('/update/{id}', [GroceryStoreOfferController::class, 'update'])->name('grocery-delivery.admin.store-offers.update');
                Route::post('/update-status', [GroceryStoreOfferController::class, 'updateStatus'])->name('grocery-delivery.admin.store-offers.updateStatus');
                Route::delete('/delete/{id}', [GroceryStoreOfferController::class, 'destroy'])->name('grocery-delivery.admin.store-offers.delete');
            });

            Route::prefix('store-tags')->group(function () {
                Route::get('/', [GroceryStoreTagController::class, 'index'])->name('grocery-delivery.admin.store-tags.index');
                Route::get('/list', [GroceryStoreTagController::class, 'list'])->name('grocery-delivery.admin.store-tags.list');
                Route::get('/create', [GroceryStoreTagController::class, 'create'])->name('grocery-delivery.admin.store-tags.create');
                Route::post('/store', [GroceryStoreTagController::class, 'store'])->name('grocery-delivery.admin.store-tags.store');
                Route::get('/edit/{id}', [GroceryStoreTagController::class, 'edit'])->name('grocery-delivery.admin.store-tags.edit');
                Route::post('/update/{id}', [GroceryStoreTagController::class, 'update'])->name('grocery-delivery.admin.store-tags.update');
                Route::post('/update-status', [GroceryStoreTagController::class, 'updateStatus'])->name('grocery-delivery.admin.store-tags.updateStatus');
                Route::delete('/delete/{id}', [GroceryStoreTagController::class, 'destroy'])->name('grocery-delivery.admin.store-tags.delete');
            });

            Route::prefix('banners')->group(function () {
                Route::get('/', [GroceryBannerController::class, 'index'])->name('grocery-delivery.admin.banners.index');
                Route::get('/list', [GroceryBannerController::class, 'list'])->name('grocery-delivery.admin.banners.list');
                Route::get('/create', [GroceryBannerController::class, 'create'])->name('grocery-delivery.admin.banners.create');
                Route::post('/store', [GroceryBannerController::class, 'store'])->name('grocery-delivery.admin.banners.store');
                Route::get('/edit/{id}', [GroceryBannerController::class, 'edit'])->name('grocery-delivery.admin.banners.edit');
                Route::post('/update/{id}', [GroceryBannerController::class, 'update'])->name('grocery-delivery.admin.banners.update');
                Route::delete('/delete/{id}', [GroceryBannerController::class, 'destroy'])->name('grocery-delivery.admin.banners.delete');
                Route::post('/update-status', [GroceryBannerController::class, 'updateStatus'])->name('grocery-delivery.admin.banners.updateStatus');
            });
        });
    });
