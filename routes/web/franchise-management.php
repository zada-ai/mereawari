<?php

use App\Http\Controllers\ManageFranchiseOwnerController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', config('jetstream.auth_session')])->group(function () {

    // Manage Franchise Owners (CRUD)
    Route::group(['prefix' => 'manage-franchise-owner', 'middleware' => 'permission:manage-franchise-owner'], function () {
        Route::get('/', [ManageFranchiseOwnerController::class, 'index'])->name('manageFranchiseOwner.index');
        Route::middleware('remove_empty_query')->get('/list', [ManageFranchiseOwnerController::class, 'list'])->name('manageFranchiseOwner.list');
        Route::get('/create', [ManageFranchiseOwnerController::class, 'create'])->name('manageFranchiseOwner.create');
        Route::post('/store', [ManageFranchiseOwnerController::class, 'store'])->name('manageFranchiseOwner.store');
        Route::get('/edit/{franchise}', [ManageFranchiseOwnerController::class, 'edit'])->name('manageFranchiseOwner.edit');
        Route::post('/update/{franchise}', [ManageFranchiseOwnerController::class, 'update'])->name('manageFranchiseOwner.update');
        Route::delete('/delete/{franchise}', [ManageFranchiseOwnerController::class, 'destroy'])->name('manageFranchiseOwner.delete');
        Route::post('/update-status', [ManageFranchiseOwnerController::class, 'updateStatus'])->name('manageFranchiseOwner.updateStatus');
        Route::get('/password/edit/{franchise}', [ManageFranchiseOwnerController::class, 'editPassword'])->name('manageFranchiseOwner.password.edit');
        Route::post('/password/update/{franchise}', [ManageFranchiseOwnerController::class, 'updatePasswords'])->name('manageFranchiseOwner.password.update');
        Route::get('/view-profile/{franchise}', [ManageFranchiseOwnerController::class, 'viewProfile'])->name('manageFranchiseOwner.viewProfile');
        Route::get('/employee-list/{franchise}', [ManageFranchiseOwnerController::class, 'employeeList'])->name('manageFranchiseOwner.employeeList');
        Route::get('/driver-list/{franchise}', [ManageFranchiseOwnerController::class, 'driverList'])->name('manageFranchiseOwner.driverList');
        Route::get('/check-mobile/{mobile}', [ManageFranchiseOwnerController::class, 'checkMobileExists']);
        Route::get('/check-email/{email}', [ManageFranchiseOwnerController::class, 'checkEmailExists']);
        Route::get('/check-mobile/{mobile}/{id}', [ManageFranchiseOwnerController::class, 'checkMobileExists'])->name('manageFranchiseOwner.checkMobileExists');
        Route::get('/check-email/{email}/{id}', [ManageFranchiseOwnerController::class, 'checkEmailExists'])->name('manageFranchiseOwner.checkEmailExists');
        Route::get('/document/{franchiseowner}', [ManageFranchiseOwnerController::class, 'document'])->name('manageFranchiseOwner.document');
        Route::get('/document-list/{franchise}', [ManageFranchiseOwnerController::class, 'driverDocumentList'])->name('manageFranchiseOwner.documentList');
        Route::get('/document-upload/{document}/{franchiseownerId}', [ManageFranchiseOwnerController::class, 'documentUpload'])->name('manageFranchiseOwner.documentUpload');
        Route::post('/document-upload/{document}/{franchiseownerId}', [ManageFranchiseOwnerController::class, 'documentUploadStore'])->name('manageFranchiseOwner.documentUploadStore');
        Route::post('/document-toggle/{documentId}/{franchiseownerId}/{status}', [ManageFranchiseOwnerController::class, 'approvOwnerDocument'])->name('manageFranchiseOwner.approveOwnerDocument');
        Route::get('/update-approve/{franchiseownerId}', [ManageFranchiseOwnerController::class, 'updateAndApprove'])->name('manageFranchiseOwner.updateAndApprove');
        Route::post('/wallet-add-amount/{franchise}', [ManageFranchiseOwnerController::class, 'walletAddAmount'])->name('manageFranchiseOwner.walletAddAmount');
        Route::get('/wallet-history/{franchise}', [ManageFranchiseOwnerController::class, 'walletHistoryList'])->name('manageFranchiseOwner.walletHistory');
        Route::get('/withdrawal-history/{franchise}', [ManageFranchiseOwnerController::class, 'wtihdrawalHistoryList'])->name('manageFranchiseOwner.withdrawalHistory');
        Route::get('/franchise-withdrawal/{franchise}', [ManageFranchiseOwnerController::class, 'franchiseWithdrawalRequest'])->name('manageFranchiseOwner.franchiseWithdrawal');
        Route::get('/bank-info/{franchise}', [ManageFranchiseOwnerController::class, 'listBankInfo'])->name('manageFranchiseOwner.bankInfo');
    });

    // Franchise Withdrawal Requests (admin view of all franchise withdrawal requests)
    Route::group(['prefix' => 'withdrawal-request-franchise', 'middleware' => 'permission:franchise-withdrawal-request'], function () {
        Route::get('/', [ManageFranchiseOwnerController::class, 'WithdrawalRequestFranchiseIndex'])->name('withdrawalRequestFranchise.index');
        Route::middleware('remove_empty_query')->get('/list', [ManageFranchiseOwnerController::class, 'WithdrawalRequestFranchiseList'])->name('withdrawalRequestFranchise.list');
        Route::get('/view-details/{franchise}', [ManageFranchiseOwnerController::class, 'WithdrawalRequestFranchiseViewDetails'])->name('withdrawalRequestFranchise.viewDetails');
        Route::middleware('remove_empty_query')->get('/amounts/{franchise_id}', [ManageFranchiseOwnerController::class, 'WithdrawalRequestAmountFranchise'])->name('withdrawalRequestFranchise.amounts');
        Route::post('/update-status', [ManageFranchiseOwnerController::class, 'updateFranchisePaymentStatus'])->name('withdrawalRequestFranchise.updateStatus');
    });

});
