<?php

use Illuminate\Support\Facades\Route;
use Modules\Ecommerce\Http\Controllers\Admin\CancellationPolicyController;
use Modules\Ecommerce\Http\Controllers\Admin\StoreProductImportController;
use Modules\Ecommerce\Http\Controllers\Customer\CustomerInvoiceController;
use Modules\Ecommerce\Http\Controllers\Admin\DashboardController;
use Modules\Ecommerce\Http\Controllers\Admin\EcommerceBannerController;
use Modules\Ecommerce\Http\Controllers\Admin\EcommerceBrandController;
use Modules\Ecommerce\Http\Controllers\Admin\EcommerceCategoryController;
use Modules\Ecommerce\Http\Controllers\Admin\EcommerceProductController;
use Modules\Ecommerce\Http\Controllers\Admin\EcommerceSettingsController;
use Modules\Ecommerce\Http\Controllers\Admin\EcommerceStoreTagController;
use Modules\Ecommerce\Http\Controllers\Admin\StoreBranchDocumentController;
use Modules\Ecommerce\Http\Controllers\Admin\StoreCatalogController;
use Modules\Ecommerce\Http\Controllers\Admin\MarketplaceOrderController;
use Modules\Ecommerce\Http\Controllers\Admin\PromoCodeController;
use Modules\Ecommerce\Http\Controllers\Admin\MarketplaceReportController;
use Modules\Ecommerce\Http\Controllers\Admin\MarketplaceReviewController;
use Modules\Ecommerce\Http\Controllers\Admin\MarketplaceReturnController;
use Modules\Ecommerce\Http\Controllers\Admin\SellerPayoutController;
use Modules\Ecommerce\Http\Controllers\Admin\RefundRequestController;
use Modules\Ecommerce\Http\Controllers\Admin\StoreController;
use Modules\Ecommerce\Http\Controllers\Admin\StoreNeededDocumentController;
use Modules\Ecommerce\Http\Controllers\Admin\StoreOwnerController;
use Modules\Ecommerce\Http\Controllers\Admin\StoreOwnerDocumentController;
use Modules\Ecommerce\Http\Controllers\Admin\StoreOwnerNeededDocumentController;
use Modules\Ecommerce\Http\Controllers\Admin\StoreOwnerStaffController;

Route::prefix('ecommerce')
    ->middleware(['web', 'auth:sanctum', config('jetstream.auth_session'), 'ecommerce_admin'])
    ->group(function () {
        // Settings stay reachable when the addon is off so admins can re-enable it.
        Route::prefix('admin')->group(function () {
            Route::get('/settings', [EcommerceSettingsController::class, 'index'])->name('ecommerce.admin.settings');
            Route::post('/settings', [EcommerceSettingsController::class, 'update'])->name('ecommerce.admin.settings.update');
        });
    });

Route::prefix('ecommerce')
    ->middleware(['web', 'auth:sanctum', config('jetstream.auth_session'), 'ecommerce_addon', 'ecommerce_admin'])
    ->group(function () {
        Route::prefix('admin')->group(function () {
            Route::get('/dashboard', [DashboardController::class, 'index'])->name('ecommerce.admin.dashboard');

            Route::prefix('promo-codes')->group(function () {
                Route::get('/', [PromoCodeController::class, 'index'])->name('ecommerce.admin.promo-codes.index');
                Route::get('/list', [PromoCodeController::class, 'list'])->name('ecommerce.admin.promo-codes.list');
                Route::get('/products', [PromoCodeController::class, 'products'])->name('ecommerce.admin.promo-codes.products');
                Route::post('/store', [PromoCodeController::class, 'store'])->middleware('ecommerce_permission:finance')->name('ecommerce.admin.promo-codes.store');
                Route::post('/update/{id}', [PromoCodeController::class, 'update'])->whereNumber('id')->middleware('ecommerce_permission:finance')->name('ecommerce.admin.promo-codes.update');
                Route::post('/toggle/{id}', [PromoCodeController::class, 'toggle'])->whereNumber('id')->middleware('ecommerce_permission:finance')->name('ecommerce.admin.promo-codes.toggle');
                Route::delete('/delete/{id}', [PromoCodeController::class, 'destroy'])->whereNumber('id')->middleware('ecommerce_permission:finance')->name('ecommerce.admin.promo-codes.delete');
            });

            Route::prefix('cancellation-policies')->group(function () {
                Route::get('/', [CancellationPolicyController::class, 'index'])->name('ecommerce.admin.cancellation-policies.index');
                Route::post('/fee-rules/{id}', [CancellationPolicyController::class, 'updateFeeRule'])->whereNumber('id')->middleware('ecommerce_permission:finance')->name('ecommerce.admin.cancellation-policies.fee-rule');
                Route::post('/{id}', [CancellationPolicyController::class, 'update'])->whereNumber('id')->middleware('ecommerce_permission:finance')->name('ecommerce.admin.cancellation-policies.update');
            });

            Route::prefix('orders')->group(function () {
                Route::get('/', [MarketplaceOrderController::class, 'index'])->name('ecommerce.admin.orders.index');
                Route::get('/list', [MarketplaceOrderController::class, 'list'])->name('ecommerce.admin.orders.list');
                Route::get('/{id}', [MarketplaceOrderController::class, 'show'])->whereNumber('id')->name('ecommerce.admin.orders.show');
                Route::get('/{id}/invoice', [MarketplaceOrderController::class, 'invoice'])->whereNumber('id')->name('ecommerce.admin.orders.invoice');
                Route::get('/{id}/detail', [MarketplaceOrderController::class, 'detail'])->whereNumber('id')->name('ecommerce.admin.orders.detail');
                Route::post('/{id}/mark-lost', [MarketplaceOrderController::class, 'markLost'])->whereNumber('id')->middleware('ecommerce_permission:support')->name('ecommerce.admin.orders.mark-lost');
                Route::post('/{id}/retry-courier', [MarketplaceOrderController::class, 'retry'])->whereNumber('id')->name('ecommerce.admin.orders.retry')->middleware('ecommerce_permission:support');
                Route::post('/{id}/cancel', [MarketplaceOrderController::class, 'cancel'])->whereNumber('id')->name('ecommerce.admin.orders.cancel')->middleware('ecommerce_permission:support');
            });

            Route::prefix('reports')->group(function () {
                Route::get('/', [MarketplaceReportController::class, 'index'])->name('ecommerce.admin.reports.index');
                Route::get('/data', [MarketplaceReportController::class, 'data'])->name('ecommerce.admin.reports.data');
                Route::get('/export', [MarketplaceReportController::class, 'export'])->name('ecommerce.admin.reports.export');
            });
            Route::prefix('reviews')->group(function () {
                Route::get('/', [MarketplaceReviewController::class, 'index'])->name('ecommerce.admin.reviews.index');
                Route::get('/list', [MarketplaceReviewController::class, 'list'])->name('ecommerce.admin.reviews.list');
                Route::post('/{id}/hide', [MarketplaceReviewController::class, 'hide'])->whereNumber('id')->middleware('ecommerce_permission:support')->name('ecommerce.admin.reviews.hide');
                Route::post('/{id}/restore', [MarketplaceReviewController::class, 'restore'])->whereNumber('id')->middleware('ecommerce_permission:support')->name('ecommerce.admin.reviews.restore');
                Route::post('/questions/{id}/hide', [MarketplaceReviewController::class, 'hideQuestion'])->whereNumber('id')->middleware('ecommerce_permission:support')->name('ecommerce.admin.reviews.questions.hide');
            });
            Route::prefix('returns')->group(function () {
                Route::get('/', [MarketplaceReturnController::class, 'index'])->name('ecommerce.admin.returns.index');
                Route::get('/list', [MarketplaceReturnController::class, 'list'])->name('ecommerce.admin.returns.list');
                Route::post('/{id}/decide', [MarketplaceReturnController::class, 'decide'])->whereNumber('id')->name('ecommerce.admin.returns.decide')->middleware('ecommerce_permission:support');
                Route::post('/{id}/retry-pickup', [MarketplaceReturnController::class, 'retryPickup'])->whereNumber('id')->name('ecommerce.admin.returns.retry-pickup')->middleware('ecommerce_permission:support');
            });
            Route::prefix('payouts')->group(function () {
                Route::get('/', [SellerPayoutController::class, 'index'])->name('ecommerce.admin.payouts.index');
                Route::get('/list', [SellerPayoutController::class, 'list'])->name('ecommerce.admin.payouts.list');
                Route::get('/balances', [SellerPayoutController::class, 'balances'])->name('ecommerce.admin.payouts.balances');
                Route::post('/build', [SellerPayoutController::class, 'build'])->name('ecommerce.admin.payouts.build')->middleware('ecommerce_permission:finance');
                Route::post('/{id}/paid', [SellerPayoutController::class, 'markPaid'])->whereNumber('id')->name('ecommerce.admin.payouts.paid')->middleware('ecommerce_permission:finance');
                Route::post('/{id}/cancel', [SellerPayoutController::class, 'cancel'])->whereNumber('id')->name('ecommerce.admin.payouts.cancel')->middleware('ecommerce_permission:finance');
                Route::post('/sellers/{storeId}/withhold', [SellerPayoutController::class, 'withhold'])->whereNumber('storeId')->name('ecommerce.admin.payouts.withhold')->middleware('ecommerce_permission:finance');
                Route::post('/sellers/{storeId}/resume', [SellerPayoutController::class, 'resume'])->whereNumber('storeId')->name('ecommerce.admin.payouts.resume')->middleware('ecommerce_permission:finance');
                Route::post('/sellers/{storeId}/adjust', [SellerPayoutController::class, 'adjust'])->whereNumber('storeId')->name('ecommerce.admin.payouts.adjust')->middleware('ecommerce_permission:finance');
            });

            Route::prefix('refund-requests')->group(function () {
                Route::get('/', [RefundRequestController::class, 'index'])->name('ecommerce.admin.refund-requests.index');
                Route::get('/list', [RefundRequestController::class, 'list'])->name('ecommerce.admin.refund-requests.list');
                Route::post('/{id}/approve', [RefundRequestController::class, 'approve'])->whereNumber('id')->name('ecommerce.admin.refund-requests.approve')->middleware('ecommerce_permission:finance');
                Route::post('/{id}/decline', [RefundRequestController::class, 'decline'])->whereNumber('id')->name('ecommerce.admin.refund-requests.decline')->middleware('ecommerce_permission:finance');
            });
            Route::get('/dashboard/stats', [DashboardController::class, 'stats'])->name('ecommerce.admin.dashboard.stats');






            Route::prefix('store-owner-needed-documents')->group(function () {
                Route::get('/', [StoreOwnerNeededDocumentController::class, 'index'])->name('ecommerce.admin.store-owner-needed-documents.index');
                Route::get('/list', [StoreOwnerNeededDocumentController::class, 'list'])->name('ecommerce.admin.store-owner-needed-documents.list');
                Route::post('/store', [StoreOwnerNeededDocumentController::class, 'store'])->name('ecommerce.admin.store-owner-needed-documents.store');
                Route::post('/update/{id}', [StoreOwnerNeededDocumentController::class, 'update'])->name('ecommerce.admin.store-owner-needed-documents.update');
                Route::post('/update-status', [StoreOwnerNeededDocumentController::class, 'updateStatus'])->name('ecommerce.admin.store-owner-needed-documents.updateStatus');
                Route::delete('/delete/{id}', [StoreOwnerNeededDocumentController::class, 'destroy'])->name('ecommerce.admin.store-owner-needed-documents.delete');
            });

            Route::prefix('store-needed-documents')->group(function () {
                Route::get('/', [StoreNeededDocumentController::class, 'index'])->name('ecommerce.admin.store-needed-documents.index');
                Route::get('/list', [StoreNeededDocumentController::class, 'list'])->name('ecommerce.admin.store-needed-documents.list');
                Route::post('/store', [StoreNeededDocumentController::class, 'store'])->name('ecommerce.admin.store-needed-documents.store');
                Route::post('/update/{id}', [StoreNeededDocumentController::class, 'update'])->name('ecommerce.admin.store-needed-documents.update');
                Route::post('/update-status', [StoreNeededDocumentController::class, 'updateStatus'])->name('ecommerce.admin.store-needed-documents.updateStatus');
                Route::delete('/delete/{id}', [StoreNeededDocumentController::class, 'destroy'])->name('ecommerce.admin.store-needed-documents.delete');
            });

            Route::get('/pending-store-owners', [StoreOwnerController::class, 'pendingIndex'])->name('ecommerce.admin.store-owners.pending');
            Route::get('/approved-store-owners', [StoreOwnerController::class, 'approvedIndex'])->name('ecommerce.admin.store-owners.approved');
            Route::get('/pending-stores', [StoreController::class, 'pendingIndex'])->name('ecommerce.admin.stores.pending');
            Route::get('/approved-stores', [StoreController::class, 'approvedIndex'])->name('ecommerce.admin.stores.approved');

            Route::prefix('store-owners')->group(function () {
                Route::get('/', [StoreOwnerController::class, 'index'])->name('ecommerce.admin.store-owners.index');
                Route::get('/list', [StoreOwnerController::class, 'list'])->name('ecommerce.admin.store-owners.list');
                Route::get('/create', [StoreOwnerController::class, 'create'])->name('ecommerce.admin.store-owners.create');
                Route::post('/store', [StoreOwnerController::class, 'store'])->name('ecommerce.admin.store-owners.store');
                Route::get('/edit/{id}', [StoreOwnerController::class, 'edit'])->name('ecommerce.admin.store-owners.edit');
                Route::post('/update/{id}', [StoreOwnerController::class, 'update'])->name('ecommerce.admin.store-owners.update');
                Route::get('/show/{id}', [StoreOwnerController::class, 'show'])->name('ecommerce.admin.store-owners.show');
                Route::get('/check-mobile/{mobile}/{userId?}', [StoreOwnerController::class, 'checkMobile'])->name('ecommerce.admin.store-owners.checkMobile');
                Route::get('/check-email/{email}/{userId?}', [StoreOwnerController::class, 'checkEmail'])->name('ecommerce.admin.store-owners.checkEmail');
                Route::post('/update-status', [StoreOwnerController::class, 'updateStatus'])->name('ecommerce.admin.store-owners.updateStatus');
                Route::delete('/delete/{id}', [StoreOwnerController::class, 'destroy'])->name('ecommerce.admin.store-owners.delete');

                Route::get('/{id}/documents', [StoreOwnerDocumentController::class, 'documents'])->name('ecommerce.admin.store-owners.documents');
                Route::get('/{id}/documents/upload/{documentId}', [StoreOwnerDocumentController::class, 'documentUpload'])->name('ecommerce.admin.store-owners.documents.upload');
                Route::post('/{id}/documents/upload/{documentId}', [StoreOwnerDocumentController::class, 'documentUploadStore'])->name('ecommerce.admin.store-owners.documents.upload.store');
                Route::post('/{id}/documents/toggle/{documentId}/{status}', [StoreOwnerDocumentController::class, 'documentToggle'])->name('ecommerce.admin.store-owners.documents.toggle');

                Route::get('/{ownerId}/staff', [StoreOwnerStaffController::class, 'index'])->name('ecommerce.admin.store-owners.staff.index');
                Route::get('/{ownerId}/staff/list', [StoreOwnerStaffController::class, 'list'])->name('ecommerce.admin.store-owners.staff.list');
                Route::get('/{ownerId}/staff/meta', [StoreOwnerStaffController::class, 'meta'])->name('ecommerce.admin.store-owners.staff.meta');
                Route::post('/{ownerId}/staff/store', [StoreOwnerStaffController::class, 'store'])->name('ecommerce.admin.store-owners.staff.store');
                Route::post('/{ownerId}/staff/update/{staffId}', [StoreOwnerStaffController::class, 'update'])->name('ecommerce.admin.store-owners.staff.update');
                Route::post('/{ownerId}/staff/deactivate/{staffId}', [StoreOwnerStaffController::class, 'deactivate'])->name('ecommerce.admin.store-owners.staff.deactivate');
            });

            Route::prefix('stores')->group(function () {
                Route::get('/', [StoreController::class, 'index'])->name('ecommerce.admin.stores.index');
                Route::get('/list', [StoreController::class, 'list'])->name('ecommerce.admin.stores.list');
                Route::get('/zones', [StoreController::class, 'zones'])->name('ecommerce.admin.stores.zones');
                Route::get('/create', [StoreController::class, 'create'])->name('ecommerce.admin.stores.create');
                Route::post('/store', [StoreController::class, 'store'])->name('ecommerce.admin.stores.store');
                Route::get('/edit/{id}', [StoreController::class, 'edit'])->name('ecommerce.admin.stores.edit');
                Route::post('/update/{id}', [StoreController::class, 'update'])->name('ecommerce.admin.stores.update');
                Route::post('/update-status', [StoreController::class, 'updateStatus'])->name('ecommerce.admin.stores.updateStatus');
                Route::delete('/delete/{id}', [StoreController::class, 'destroy'])->name('ecommerce.admin.stores.delete');

                Route::get('/{id}/documents', [StoreBranchDocumentController::class, 'documents'])->name('ecommerce.admin.stores.documents');
                Route::get('/{id}/documents/upload/{documentId}', [StoreBranchDocumentController::class, 'documentUpload'])->name('ecommerce.admin.stores.documents.upload');
                Route::post('/{id}/documents/upload/{documentId}', [StoreBranchDocumentController::class, 'documentUploadStore'])->name('ecommerce.admin.stores.documents.upload.store');
                Route::post('/{id}/documents/toggle/{documentId}/{status}', [StoreBranchDocumentController::class, 'documentToggle'])->name('ecommerce.admin.stores.documents.toggle');

                Route::prefix('{storeId}/catalog/product-import')->group(function () {
                    Route::get('/', [StoreProductImportController::class, 'page'])->name('ecommerce.admin.stores.catalog.product-import');
                    Route::get('/template', [StoreProductImportController::class, 'template'])->name('ecommerce.admin.stores.catalog.product-import.template');
                    Route::get('/export', [StoreProductImportController::class, 'export'])->name('ecommerce.admin.stores.catalog.product-import.export');
                    Route::get('/batches', [StoreProductImportController::class, 'history'])->name('ecommerce.admin.stores.catalog.product-import.batches');
                    Route::post('/', [StoreProductImportController::class, 'start'])->middleware('throttle:20,1')->name('ecommerce.admin.stores.catalog.product-import.run');
                    Route::get('/batches/{id}', [StoreProductImportController::class, 'show'])->name('ecommerce.admin.stores.catalog.product-import.batches.show');
                    Route::post('/batches/{id}/confirm', [StoreProductImportController::class, 'confirm'])->middleware('throttle:20,1')->name('ecommerce.admin.stores.catalog.product-import.batches.confirm');
                    Route::get('/batches/{id}/report', [StoreProductImportController::class, 'report'])->name('ecommerce.admin.stores.catalog.product-import.batches.report');
                });

                Route::prefix('{storeId}/catalog')->group(function () {
                    Route::get('/', [StoreCatalogController::class, 'index'])->name('ecommerce.admin.stores.catalog.index');
                    Route::get('/list', [StoreCatalogController::class, 'list'])->name('ecommerce.admin.stores.catalog.list');

                    Route::get('/products/create', [EcommerceProductController::class, 'create'])->name('ecommerce.admin.stores.catalog.products.create');
                    Route::get('/products/edit/{id}', [EcommerceProductController::class, 'edit'])->name('ecommerce.admin.stores.catalog.products.edit');
                    Route::post('/products/store', [EcommerceProductController::class, 'store'])->name('ecommerce.admin.stores.catalog.products.store');
                    Route::post('/products/update/{id}', [EcommerceProductController::class, 'update'])->name('ecommerce.admin.stores.catalog.products.update');
                    Route::delete('/products/delete/{id}', [EcommerceProductController::class, 'destroy'])->name('ecommerce.admin.stores.catalog.products.delete');
                    Route::post('/products/{id}/images', [EcommerceProductController::class, 'addImage'])->name('ecommerce.admin.stores.catalog.products.images.store');
                    Route::patch('/products/{id}/images/{imageId}', [EcommerceProductController::class, 'updateImage'])->name('ecommerce.admin.stores.catalog.products.images.update');
                    Route::delete('/products/{id}/images/{imageId}', [EcommerceProductController::class, 'removeImage'])->name('ecommerce.admin.stores.catalog.products.images.delete');
                });
            });

            Route::prefix('products')->group(function () {
                Route::get('/', [EcommerceProductController::class, 'index'])->name('ecommerce.admin.products.index');
                Route::get('/list', [StoreCatalogController::class, 'all'])->name('ecommerce.admin.products.list');
                Route::post('/update-status', [EcommerceProductController::class, 'updateStatus'])->name('ecommerce.admin.products.updateStatus');
            });

            Route::prefix('categories')->group(function () {
                Route::get('/', [EcommerceCategoryController::class, 'index'])->name('ecommerce.admin.categories.index');
                Route::get('/list', [EcommerceCategoryController::class, 'list'])->name('ecommerce.admin.categories.list');
                Route::get('/create', [EcommerceCategoryController::class, 'create'])->name('ecommerce.admin.categories.create');
                Route::post('/store', [EcommerceCategoryController::class, 'store'])->name('ecommerce.admin.categories.store');
                Route::get('/edit/{id}', [EcommerceCategoryController::class, 'edit'])->name('ecommerce.admin.categories.edit');
                Route::post('/update/{id}', [EcommerceCategoryController::class, 'update'])->name('ecommerce.admin.categories.update');
                Route::post('/update-status', [EcommerceCategoryController::class, 'updateStatus'])->name('ecommerce.admin.categories.updateStatus');
                Route::delete('/delete/{id}', [EcommerceCategoryController::class, 'destroy'])->name('ecommerce.admin.categories.delete');
            });

            Route::prefix('brands')->group(function () {
                Route::get('/', [EcommerceBrandController::class, 'index'])->name('ecommerce.admin.brands.index');
                Route::get('/list', [EcommerceBrandController::class, 'list'])->name('ecommerce.admin.brands.list');
                Route::post('/store', [EcommerceBrandController::class, 'store'])->name('ecommerce.admin.brands.store');
                Route::post('/update/{id}', [EcommerceBrandController::class, 'update'])->name('ecommerce.admin.brands.update');
                Route::post('/update-status', [EcommerceBrandController::class, 'updateStatus'])->name('ecommerce.admin.brands.updateStatus');
                Route::delete('/delete/{id}', [EcommerceBrandController::class, 'destroy'])->name('ecommerce.admin.brands.delete');
            });

            Route::prefix('store-tags')->group(function () {
                Route::get('/', [EcommerceStoreTagController::class, 'index'])->name('ecommerce.admin.store-tags.index');
                Route::get('/list', [EcommerceStoreTagController::class, 'list'])->name('ecommerce.admin.store-tags.list');
                Route::get('/create', [EcommerceStoreTagController::class, 'create'])->name('ecommerce.admin.store-tags.create');
                Route::post('/store', [EcommerceStoreTagController::class, 'store'])->name('ecommerce.admin.store-tags.store');
                Route::get('/edit/{id}', [EcommerceStoreTagController::class, 'edit'])->name('ecommerce.admin.store-tags.edit');
                Route::post('/update/{id}', [EcommerceStoreTagController::class, 'update'])->name('ecommerce.admin.store-tags.update');
                Route::post('/update-status', [EcommerceStoreTagController::class, 'updateStatus'])->name('ecommerce.admin.store-tags.updateStatus');
                Route::delete('/delete/{id}', [EcommerceStoreTagController::class, 'destroy'])->name('ecommerce.admin.store-tags.delete');
            });

            Route::prefix('banners')->group(function () {
                Route::get('/', [EcommerceBannerController::class, 'index'])->name('ecommerce.admin.banners.index');
                Route::get('/list', [EcommerceBannerController::class, 'list'])->name('ecommerce.admin.banners.list');
                Route::get('/create', [EcommerceBannerController::class, 'create'])->name('ecommerce.admin.banners.create');
                Route::post('/store', [EcommerceBannerController::class, 'store'])->name('ecommerce.admin.banners.store');
                Route::get('/edit/{id}', [EcommerceBannerController::class, 'edit'])->name('ecommerce.admin.banners.edit');
                Route::post('/update/{id}', [EcommerceBannerController::class, 'update'])->name('ecommerce.admin.banners.update');
                Route::delete('/delete/{id}', [EcommerceBannerController::class, 'destroy'])->name('ecommerce.admin.banners.delete');
                Route::post('/update-status', [EcommerceBannerController::class, 'updateStatus'])->name('ecommerce.admin.banners.updateStatus');
            });
        });
    });

// The customer's invoice page: no login, only the short-lived signed link from the orders API.
Route::middleware(['web', 'signed'])->get('/ecommerce/invoice/{order}', [CustomerInvoiceController::class, 'show'])->whereUuid('order')->name('ecommerce.invoice.show');
