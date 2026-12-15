<?php

use Illuminate\Support\Facades\Route;
use Modules\Pharmacy\Http\Controllers\Admin\StoreCatalogImportController;
use Modules\Pharmacy\Http\Controllers\Admin\CancellationPolicyController;
use Modules\Pharmacy\Http\Controllers\Admin\DashboardController;
use Modules\Pharmacy\Http\Controllers\Admin\PharmacyBannerController;
use Modules\Pharmacy\Http\Controllers\Admin\PharmacyCategoryController;
use Modules\Pharmacy\Http\Controllers\Admin\PharmacyOrderController;
use Modules\Pharmacy\Http\Controllers\Admin\PharmacyProductController;
use Modules\Pharmacy\Http\Controllers\Admin\PharmacyPromoCodeController;
use Modules\Pharmacy\Http\Controllers\Admin\PrescriptionController;
use Modules\Pharmacy\Http\Controllers\Admin\PharmacyRefundRequestController;
use Modules\Pharmacy\Http\Controllers\Admin\PharmacySettingsController;
use Modules\Pharmacy\Http\Controllers\Admin\PharmacyStoreOfferController;
use Modules\Pharmacy\Http\Controllers\Admin\PharmacyStorePayoutController;
use Modules\Pharmacy\Http\Controllers\Admin\PharmacyStoreTagController;
use Modules\Pharmacy\Http\Controllers\Admin\ReportsController;
use Modules\Pharmacy\Http\Controllers\Admin\StoreBranchDocumentController;
use Modules\Pharmacy\Http\Controllers\Admin\StoreCatalogController;
use Modules\Pharmacy\Http\Controllers\Admin\StoreController;
use Modules\Pharmacy\Http\Controllers\Admin\StoreNeededDocumentController;
use Modules\Pharmacy\Http\Controllers\Admin\StoreOwnerController;
use Modules\Pharmacy\Http\Controllers\Admin\StoreOwnerDocumentController;
use Modules\Pharmacy\Http\Controllers\Admin\StoreOwnerNeededDocumentController;
use Modules\Pharmacy\Http\Controllers\Admin\StoreOwnerStaffController;

Route::prefix('pharmacy-delivery')
    ->middleware(['web', 'auth:sanctum', config('jetstream.auth_session'), 'pharmacy_admin'])
    ->group(function () {
        // Settings stay reachable when the addon is off so admins can re-enable it.
        Route::prefix('admin')->group(function () {
            Route::get('/settings', [PharmacySettingsController::class, 'index'])->name('pharmacy-delivery.admin.settings');
            Route::post('/settings', [PharmacySettingsController::class, 'update'])->name('pharmacy-delivery.admin.settings.update');
            Route::post('/settings/zones/{zone}/enable-delivery', [PharmacySettingsController::class, 'enableZoneDelivery'])->name('pharmacy-delivery.admin.settings.enableZoneDelivery');
        });
    });

Route::prefix('pharmacy-delivery')
    ->middleware(['web', 'auth:sanctum', config('jetstream.auth_session'), 'pharmacy_addon', 'pharmacy_admin'])
    ->group(function () {
        Route::prefix('admin')->group(function () {
            Route::get('/dashboard', [DashboardController::class, 'index'])->name('pharmacy-delivery.admin.dashboard');
            Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->name('pharmacy-delivery.admin.dashboard.stats');

            Route::prefix('reports')->group(function () {
                Route::get('/', [ReportsController::class, 'index'])->name('pharmacy-delivery.admin.reports.index');
                Route::get('/data', [ReportsController::class, 'data'])->name('pharmacy-delivery.admin.reports.data');
                Route::post('/export', [ReportsController::class, 'export'])->name('pharmacy-delivery.admin.reports.export');
            });

            Route::prefix('orders')->group(function () {
                Route::get('/', [PharmacyOrderController::class, 'index'])->name('pharmacy-delivery.admin.orders.index');
                Route::get('/list', [PharmacyOrderController::class, 'list'])->name('pharmacy-delivery.admin.orders.list');
                Route::get('/eligible-drivers', [PharmacyOrderController::class, 'eligibleDrivers'])->name('pharmacy-delivery.admin.orders.eligible-drivers');
                Route::get('/view/{id}', [PharmacyOrderController::class, 'viewDetails'])->name('pharmacy-delivery.admin.orders.view');
                Route::post('/{id}/accept', [PharmacyOrderController::class, 'accept'])->name('pharmacy-delivery.admin.orders.accept');
                Route::post('/{id}/mark-dispensing', [PharmacyOrderController::class, 'markDispensing'])->name('pharmacy-delivery.admin.orders.mark-dispensing');
                Route::post('/{id}/mark-ready', [PharmacyOrderController::class, 'markReady'])->name('pharmacy-delivery.admin.orders.mark-ready');
                Route::post('/{id}/assign-driver', [PharmacyOrderController::class, 'assignDriver'])->name('pharmacy-delivery.admin.orders.assign-driver');
                Route::post('/{id}/unassign-driver', [PharmacyOrderController::class, 'unassignDriver'])->name('pharmacy-delivery.admin.orders.unassign-driver');
                Route::post('/{id}/redispatch', [PharmacyOrderController::class, 'redispatch'])->name('pharmacy-delivery.admin.orders.redispatch');
                Route::post('/{id}/cancel', [PharmacyOrderController::class, 'cancel'])->name('pharmacy-delivery.admin.orders.cancel');
                Route::get('/download-invoice/{id}', [PharmacyOrderController::class, 'downloadInvoice'])->name('pharmacy-delivery.admin.orders.download-invoice');
            });

            Route::prefix('prescriptions')->group(function () {
                Route::get('/', [PrescriptionController::class, 'index'])->name('pharmacy-delivery.admin.prescriptions.index');
                Route::get('/list', [PrescriptionController::class, 'list'])->name('pharmacy-delivery.admin.prescriptions.list');
                Route::get('/{id}', [PrescriptionController::class, 'show'])->name('pharmacy-delivery.admin.prescriptions.show');
                Route::post('/{id}/review', [PrescriptionController::class, 'review'])->name('pharmacy-delivery.admin.prescriptions.review');
            });

            Route::prefix('refund-requests')->group(function () {
                Route::get('/', [PharmacyRefundRequestController::class, 'index'])->name('pharmacy-delivery.admin.refund-requests.index');
                Route::get('/list', [PharmacyRefundRequestController::class, 'list'])->name('pharmacy-delivery.admin.refund-requests.list');
                Route::post('/{id}/approve', [PharmacyRefundRequestController::class, 'approve'])->name('pharmacy-delivery.admin.refund-requests.approve');
                Route::post('/{id}/decline', [PharmacyRefundRequestController::class, 'decline'])->name('pharmacy-delivery.admin.refund-requests.decline');
            });

            Route::prefix('payouts')->group(function () {
                Route::get('/', [PharmacyStorePayoutController::class, 'index'])->name('pharmacy-delivery.admin.payouts.index');
                Route::get('/list', [PharmacyStorePayoutController::class, 'list'])->name('pharmacy-delivery.admin.payouts.list');
                Route::get('/stores', [PharmacyStorePayoutController::class, 'storeOptions'])->name('pharmacy-delivery.admin.payouts.stores');
                Route::post('/create-batch', [PharmacyStorePayoutController::class, 'createBatch'])->name('pharmacy-delivery.admin.payouts.create-batch');
                Route::get('/{id}', [PharmacyStorePayoutController::class, 'show'])->name('pharmacy-delivery.admin.payouts.show');
                Route::post('/{id}/mark-paid', [PharmacyStorePayoutController::class, 'markPaid'])->name('pharmacy-delivery.admin.payouts.mark-paid');
                Route::post('/{id}/cancel', [PharmacyStorePayoutController::class, 'cancel'])->name('pharmacy-delivery.admin.payouts.cancel');
            });

            Route::prefix('cancellation-policies')->group(function () {
                Route::get('/', [CancellationPolicyController::class, 'index'])->name('pharmacy-delivery.admin.cancellation-policies.index');
                Route::post('/fee-rules/{id}', [CancellationPolicyController::class, 'updateFeeRule'])->name('pharmacy-delivery.admin.cancellation-policies.fee-rules.update');
                Route::post('/reasons/{id}', [CancellationPolicyController::class, 'updateReason'])->name('pharmacy-delivery.admin.cancellation-policies.reasons.update');
                Route::post('/{id}', [CancellationPolicyController::class, 'update'])->name('pharmacy-delivery.admin.cancellation-policies.update');
            });

            Route::prefix('store-owner-needed-documents')->group(function () {
                Route::get('/', [StoreOwnerNeededDocumentController::class, 'index'])->name('pharmacy-delivery.admin.store-owner-needed-documents.index');
                Route::get('/list', [StoreOwnerNeededDocumentController::class, 'list'])->name('pharmacy-delivery.admin.store-owner-needed-documents.list');
                Route::post('/store', [StoreOwnerNeededDocumentController::class, 'store'])->name('pharmacy-delivery.admin.store-owner-needed-documents.store');
                Route::post('/update/{id}', [StoreOwnerNeededDocumentController::class, 'update'])->name('pharmacy-delivery.admin.store-owner-needed-documents.update');
                Route::post('/update-status', [StoreOwnerNeededDocumentController::class, 'updateStatus'])->name('pharmacy-delivery.admin.store-owner-needed-documents.updateStatus');
                Route::delete('/delete/{id}', [StoreOwnerNeededDocumentController::class, 'destroy'])->name('pharmacy-delivery.admin.store-owner-needed-documents.delete');
            });

            Route::prefix('store-needed-documents')->group(function () {
                Route::get('/', [StoreNeededDocumentController::class, 'index'])->name('pharmacy-delivery.admin.store-needed-documents.index');
                Route::get('/list', [StoreNeededDocumentController::class, 'list'])->name('pharmacy-delivery.admin.store-needed-documents.list');
                Route::post('/store', [StoreNeededDocumentController::class, 'store'])->name('pharmacy-delivery.admin.store-needed-documents.store');
                Route::post('/update/{id}', [StoreNeededDocumentController::class, 'update'])->name('pharmacy-delivery.admin.store-needed-documents.update');
                Route::post('/update-status', [StoreNeededDocumentController::class, 'updateStatus'])->name('pharmacy-delivery.admin.store-needed-documents.updateStatus');
                Route::delete('/delete/{id}', [StoreNeededDocumentController::class, 'destroy'])->name('pharmacy-delivery.admin.store-needed-documents.delete');
            });

            Route::get('/pending-store-owners', [StoreOwnerController::class, 'pendingIndex'])->name('pharmacy-delivery.admin.store-owners.pending');
            Route::get('/approved-store-owners', [StoreOwnerController::class, 'approvedIndex'])->name('pharmacy-delivery.admin.store-owners.approved');
            Route::get('/pending-stores', [StoreController::class, 'pendingIndex'])->name('pharmacy-delivery.admin.stores.pending');
            Route::get('/approved-stores', [StoreController::class, 'approvedIndex'])->name('pharmacy-delivery.admin.stores.approved');

            Route::prefix('store-owners')->group(function () {
                Route::get('/', [StoreOwnerController::class, 'index'])->name('pharmacy-delivery.admin.store-owners.index');
                Route::get('/list', [StoreOwnerController::class, 'list'])->name('pharmacy-delivery.admin.store-owners.list');
                Route::get('/create', [StoreOwnerController::class, 'create'])->name('pharmacy-delivery.admin.store-owners.create');
                Route::post('/store', [StoreOwnerController::class, 'store'])->name('pharmacy-delivery.admin.store-owners.store');
                Route::get('/edit/{id}', [StoreOwnerController::class, 'edit'])->name('pharmacy-delivery.admin.store-owners.edit');
                Route::post('/update/{id}', [StoreOwnerController::class, 'update'])->name('pharmacy-delivery.admin.store-owners.update');
                Route::get('/show/{id}', [StoreOwnerController::class, 'show'])->name('pharmacy-delivery.admin.store-owners.show');
                Route::get('/check-mobile/{mobile}/{userId?}', [StoreOwnerController::class, 'checkMobile'])->name('pharmacy-delivery.admin.store-owners.checkMobile');
                Route::get('/check-email/{email}/{userId?}', [StoreOwnerController::class, 'checkEmail'])->name('pharmacy-delivery.admin.store-owners.checkEmail');
                Route::post('/update-status', [StoreOwnerController::class, 'updateStatus'])->name('pharmacy-delivery.admin.store-owners.updateStatus');
                Route::delete('/delete/{id}', [StoreOwnerController::class, 'destroy'])->name('pharmacy-delivery.admin.store-owners.delete');

                Route::get('/{id}/documents', [StoreOwnerDocumentController::class, 'documents'])->name('pharmacy-delivery.admin.store-owners.documents');
                Route::get('/{id}/documents/upload/{documentId}', [StoreOwnerDocumentController::class, 'documentUpload'])->name('pharmacy-delivery.admin.store-owners.documents.upload');
                Route::post('/{id}/documents/upload/{documentId}', [StoreOwnerDocumentController::class, 'documentUploadStore'])->name('pharmacy-delivery.admin.store-owners.documents.upload.store');
                Route::post('/{id}/documents/toggle/{documentId}/{status}', [StoreOwnerDocumentController::class, 'documentToggle'])->name('pharmacy-delivery.admin.store-owners.documents.toggle');

                Route::get('/{ownerId}/staff', [StoreOwnerStaffController::class, 'index'])->name('pharmacy-delivery.admin.store-owners.staff.index');
                Route::get('/{ownerId}/staff/list', [StoreOwnerStaffController::class, 'list'])->name('pharmacy-delivery.admin.store-owners.staff.list');
                Route::get('/{ownerId}/staff/meta', [StoreOwnerStaffController::class, 'meta'])->name('pharmacy-delivery.admin.store-owners.staff.meta');
                Route::post('/{ownerId}/staff/store', [StoreOwnerStaffController::class, 'store'])->name('pharmacy-delivery.admin.store-owners.staff.store');
                Route::post('/{ownerId}/staff/update/{staffId}', [StoreOwnerStaffController::class, 'update'])->name('pharmacy-delivery.admin.store-owners.staff.update');
                Route::post('/{ownerId}/staff/deactivate/{staffId}', [StoreOwnerStaffController::class, 'deactivate'])->name('pharmacy-delivery.admin.store-owners.staff.deactivate');
            });

            Route::prefix('stores')->group(function () {
                Route::get('/', [StoreController::class, 'index'])->name('pharmacy-delivery.admin.stores.index');
                Route::get('/list', [StoreController::class, 'list'])->name('pharmacy-delivery.admin.stores.list');
                Route::get('/zones', [StoreController::class, 'zones'])->name('pharmacy-delivery.admin.stores.zones');
                Route::get('/create', [StoreController::class, 'create'])->name('pharmacy-delivery.admin.stores.create');
                Route::post('/store', [StoreController::class, 'store'])->name('pharmacy-delivery.admin.stores.store');
                Route::get('/edit/{id}', [StoreController::class, 'edit'])->name('pharmacy-delivery.admin.stores.edit');
                Route::post('/update/{id}', [StoreController::class, 'update'])->name('pharmacy-delivery.admin.stores.update');
                Route::post('/update-status', [StoreController::class, 'updateStatus'])->name('pharmacy-delivery.admin.stores.updateStatus');
                Route::delete('/delete/{id}', [StoreController::class, 'destroy'])->name('pharmacy-delivery.admin.stores.delete');

                Route::get('/{id}/documents', [StoreBranchDocumentController::class, 'documents'])->name('pharmacy-delivery.admin.stores.documents');
                Route::get('/{id}/documents/upload/{documentId}', [StoreBranchDocumentController::class, 'documentUpload'])->name('pharmacy-delivery.admin.stores.documents.upload');
                Route::post('/{id}/documents/upload/{documentId}', [StoreBranchDocumentController::class, 'documentUploadStore'])->name('pharmacy-delivery.admin.stores.documents.upload.store');
                Route::post('/{id}/documents/toggle/{documentId}/{status}', [StoreBranchDocumentController::class, 'documentToggle'])->name('pharmacy-delivery.admin.stores.documents.toggle');

                Route::prefix('{storeId}/catalog/import')->group(function () {
                    Route::get('/', [StoreCatalogImportController::class, 'page'])->name('pharmacy-delivery.admin.stores.catalog.import');
                    Route::get('/template', [StoreCatalogImportController::class, 'template'])->name('pharmacy-delivery.admin.stores.catalog.import.template');
                    Route::get('/export', [StoreCatalogImportController::class, 'export'])->name('pharmacy-delivery.admin.stores.catalog.import.export');
                    Route::get('/batches', [StoreCatalogImportController::class, 'history'])->name('pharmacy-delivery.admin.stores.catalog.import.batches');
                    Route::post('/', [StoreCatalogImportController::class, 'start'])->middleware('throttle:20,1')->name('pharmacy-delivery.admin.stores.catalog.import.run');
                    Route::get('/batches/{id}', [StoreCatalogImportController::class, 'show'])->name('pharmacy-delivery.admin.stores.catalog.import.batches.show');
                    Route::post('/batches/{id}/confirm', [StoreCatalogImportController::class, 'confirm'])->middleware('throttle:20,1')->name('pharmacy-delivery.admin.stores.catalog.import.batches.confirm');
                    Route::get('/batches/{id}/report', [StoreCatalogImportController::class, 'report'])->name('pharmacy-delivery.admin.stores.catalog.import.batches.report');
                });

                Route::prefix('{storeId}/catalog')->group(function () {
                    Route::get('/', [StoreCatalogController::class, 'index'])->name('pharmacy-delivery.admin.stores.catalog.index');
                    Route::get('/list', [StoreCatalogController::class, 'list'])->name('pharmacy-delivery.admin.stores.catalog.list');

                    Route::get('/categories/create', [PharmacyCategoryController::class, 'create'])->name('pharmacy-delivery.admin.stores.catalog.categories.create');
                    Route::get('/categories/edit/{id}', [PharmacyCategoryController::class, 'edit'])->name('pharmacy-delivery.admin.stores.catalog.categories.edit');
                    Route::post('/categories/store', [PharmacyCategoryController::class, 'store'])->name('pharmacy-delivery.admin.stores.catalog.categories.store');
                    Route::post('/categories/update/{id}', [PharmacyCategoryController::class, 'update'])->name('pharmacy-delivery.admin.stores.catalog.categories.update');
                    Route::post('/categories/update-status', [PharmacyCategoryController::class, 'updateStatus'])->name('pharmacy-delivery.admin.stores.catalog.categories.updateStatus');
                    Route::delete('/categories/delete/{id}', [PharmacyCategoryController::class, 'destroy'])->name('pharmacy-delivery.admin.stores.catalog.categories.delete');

                    Route::get('/products/create', [PharmacyProductController::class, 'create'])->name('pharmacy-delivery.admin.stores.catalog.products.create');
                    Route::get('/products/edit/{id}', [PharmacyProductController::class, 'edit'])->name('pharmacy-delivery.admin.stores.catalog.products.edit');
                    Route::post('/products/store', [PharmacyProductController::class, 'store'])->name('pharmacy-delivery.admin.stores.catalog.products.store');
                    Route::post('/products/update/{id}', [PharmacyProductController::class, 'update'])->name('pharmacy-delivery.admin.stores.catalog.products.update');
                    Route::post('/products/update-status', [PharmacyProductController::class, 'updateStatus'])->name('pharmacy-delivery.admin.stores.catalog.products.updateStatus');
                    Route::delete('/products/delete/{id}', [PharmacyProductController::class, 'destroy'])->name('pharmacy-delivery.admin.stores.catalog.products.delete');
                });
            });

            Route::prefix('promo-codes')->group(function () {
                Route::get('/', [PharmacyPromoCodeController::class, 'index'])->name('pharmacy-delivery.admin.promo-codes.index');
                Route::get('/list', [PharmacyPromoCodeController::class, 'list'])->name('pharmacy-delivery.admin.promo-codes.list');
                Route::get('/create', [PharmacyPromoCodeController::class, 'create'])->name('pharmacy-delivery.admin.promo-codes.create');
                Route::post('/store', [PharmacyPromoCodeController::class, 'store'])->name('pharmacy-delivery.admin.promo-codes.store');
                Route::get('/edit/{id}', [PharmacyPromoCodeController::class, 'edit'])->name('pharmacy-delivery.admin.promo-codes.edit');
                Route::post('/update/{id}', [PharmacyPromoCodeController::class, 'update'])->name('pharmacy-delivery.admin.promo-codes.update');
                Route::post('/update-status', [PharmacyPromoCodeController::class, 'updateStatus'])->name('pharmacy-delivery.admin.promo-codes.updateStatus');
                Route::delete('/delete/{id}', [PharmacyPromoCodeController::class, 'destroy'])->name('pharmacy-delivery.admin.promo-codes.delete');
                Route::get('/store-catalog/{storeId}', [PharmacyPromoCodeController::class, 'storeCatalog'])->name('pharmacy-delivery.admin.promo-codes.store-catalog');
            });

            Route::prefix('store-offers')->group(function () {
                Route::get('/', [PharmacyStoreOfferController::class, 'index'])->name('pharmacy-delivery.admin.store-offers.index');
                Route::get('/list', [PharmacyStoreOfferController::class, 'list'])->name('pharmacy-delivery.admin.store-offers.list');
                Route::get('/create', [PharmacyStoreOfferController::class, 'create'])->name('pharmacy-delivery.admin.store-offers.create');
                Route::post('/store', [PharmacyStoreOfferController::class, 'store'])->name('pharmacy-delivery.admin.store-offers.store');
                Route::get('/edit/{id}', [PharmacyStoreOfferController::class, 'edit'])->name('pharmacy-delivery.admin.store-offers.edit');
                Route::post('/update/{id}', [PharmacyStoreOfferController::class, 'update'])->name('pharmacy-delivery.admin.store-offers.update');
                Route::post('/update-status', [PharmacyStoreOfferController::class, 'updateStatus'])->name('pharmacy-delivery.admin.store-offers.updateStatus');
                Route::delete('/delete/{id}', [PharmacyStoreOfferController::class, 'destroy'])->name('pharmacy-delivery.admin.store-offers.delete');
            });

            Route::prefix('store-tags')->group(function () {
                Route::get('/', [PharmacyStoreTagController::class, 'index'])->name('pharmacy-delivery.admin.store-tags.index');
                Route::get('/list', [PharmacyStoreTagController::class, 'list'])->name('pharmacy-delivery.admin.store-tags.list');
                Route::get('/create', [PharmacyStoreTagController::class, 'create'])->name('pharmacy-delivery.admin.store-tags.create');
                Route::post('/store', [PharmacyStoreTagController::class, 'store'])->name('pharmacy-delivery.admin.store-tags.store');
                Route::get('/edit/{id}', [PharmacyStoreTagController::class, 'edit'])->name('pharmacy-delivery.admin.store-tags.edit');
                Route::post('/update/{id}', [PharmacyStoreTagController::class, 'update'])->name('pharmacy-delivery.admin.store-tags.update');
                Route::post('/update-status', [PharmacyStoreTagController::class, 'updateStatus'])->name('pharmacy-delivery.admin.store-tags.updateStatus');
                Route::delete('/delete/{id}', [PharmacyStoreTagController::class, 'destroy'])->name('pharmacy-delivery.admin.store-tags.delete');
            });

            Route::prefix('banners')->group(function () {
                Route::get('/', [PharmacyBannerController::class, 'index'])->name('pharmacy-delivery.admin.banners.index');
                Route::get('/list', [PharmacyBannerController::class, 'list'])->name('pharmacy-delivery.admin.banners.list');
                Route::get('/create', [PharmacyBannerController::class, 'create'])->name('pharmacy-delivery.admin.banners.create');
                Route::post('/store', [PharmacyBannerController::class, 'store'])->name('pharmacy-delivery.admin.banners.store');
                Route::get('/edit/{id}', [PharmacyBannerController::class, 'edit'])->name('pharmacy-delivery.admin.banners.edit');
                Route::post('/update/{id}', [PharmacyBannerController::class, 'update'])->name('pharmacy-delivery.admin.banners.update');
                Route::delete('/delete/{id}', [PharmacyBannerController::class, 'destroy'])->name('pharmacy-delivery.admin.banners.delete');
                Route::post('/update-status', [PharmacyBannerController::class, 'updateStatus'])->name('pharmacy-delivery.admin.banners.updateStatus');
            });
        });
    });
