<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use App\Http\Controllers\ManageFranchiseOwnerController;
use App\Http\Controllers\FranchiseDetailController;
use App\Http\Controllers\FranchiseOwnerManagementController;
use App\Http\Controllers\FranchiseDriverController;
use App\Http\Controllers\FranchiseOwnerDashBoardController;
use App\Http\Controllers\FranchisePromoController;




//franchise details
Route::group(['prefix' => 'employee-franchise'], function () {
    Route::get('/', [FranchiseDetailController::class, 'index'])->name('franchise.index');
    Route::middleware('remove_empty_query')->get('/list', [FranchiseDetailController::class, 'list'])->name('franchise.list');
    Route::get('/create', [FranchiseDetailController::class, 'create'])->name('franchise.create');
    Route::post('/store', [FranchiseDetailController::class, 'store'])->name('franchise.store');
    Route::post('/update/{franchiseDetail}', [FranchiseDetailController::class, 'update'])->name('franchise.update');
    Route::get('/edit/{franchiseDetail}', [FranchiseDetailController::class, 'edit'])->name('franchise.edit');
    Route::get('/password/edit/{franchiseDetail}', [FranchiseDetailController::class, 'editPassword'])->name('franchise.password.edit');
    Route::post('/password/update/{franchiseDetail}', [FranchiseDetailController::class, 'updatePasswords'])->name('franchise.password.update');
    Route::delete('/delete/{franchiseDetail}', [FranchiseDetailController::class, 'destroy'])->name('franchise.destroy');
    Route::post('/update-status', [FranchiseDetailController::class, 'updateStatus'])->name('franchise.updateDocumentStatus');
    Route::get('/password/edit/{franchiseDetail}', [FranchiseDetailController::class, 'editPassword'])->name('franchise.password.edit');
    Route::post('/password/update/{franchiseDetail}', [FranchiseDetailController::class, 'updatePasswords'])->name('franchise.password.update');
});

//franchise owner needed document
Route::group(['prefix' => 'franchise-owner-needed-documents'], function () {
    Route::get('/', [FranchiseOwnerManagementController::class, 'ownerNeededDocumentIndex'])->name('ownerneeddocuments.index');
    Route::middleware('remove_empty_query')->get('/list', [FranchiseOwnerManagementController::class, 'ownerNeededDocumentList'])->name('ownerneeddocuments.list');
    Route::get('/create', [FranchiseOwnerManagementController::class, 'ownerNeededDocumentCreate'])->name('ownerneeddocuments.create');
    Route::post('/store', [FranchiseOwnerManagementController::class, 'ownerNeededDocumentStore'])->name('ownerneeddocuments.store');
    Route::get('/edit/{document}', [FranchiseOwnerManagementController::class, 'ownerNeededDocumentEdit'])->name('ownerneeddocuments.edit');
    Route::post('/update/{document}', [FranchiseOwnerManagementController::class, 'ownerNeededDocumentUpdate'])->name('ownerneeddocuments.update');
    Route::post('/toggle', [FranchiseOwnerManagementController::class, 'ownerNeededDocumentToggle'])->name('ownerneeddocuments.updatestatus');
    Route::delete('/delete/{document}', [FranchiseOwnerManagementController::class, 'ownerNeededDocumentDelete'])->name('ownerneeddocuments.delete');
});


Route::group(['prefix' => 'approved-franchise-drivers'], function () {
    Route::middleware(['permission:view-franchise-approved-drivers'])->get('/', [FranchiseDriverController::class, 'franchiseapprovedDriverIndex'])->name('franchiseapproveddriver.Index');
    Route::middleware(['permission:add-franchise-driver'])->get('/create', [FranchiseDriverController::class, 'create'])->name('franchiseapproveddriver.create');    
    Route::post('/store', [FranchiseDriverController::class, 'store'])->name('approveddriver.store');
    Route::middleware(['permission:edit-franchise-driver'])->get('/edit/{id}', [FranchiseDriverController::class, 'edit'])->name('franchiseapproveddriver.edit');
    Route::post('/update/{driver}', [FranchiseDriverController::class, 'update'])->name('franchiseapproveddriver.update');
    Route::middleware(['permission:edit-franchise-driver'])->get('/password/edit/{id}', [FranchiseDriverController::class, 'editPassword'])->name('franchisedrivers.password.edit');
    Route::post('/password/update/{driver}', [FranchiseDriverController::class, 'updatePasswords'])->name('franchisedrivers.password.update');
    Route::post('/disapprove/{driver}', [FranchiseDriverController::class, 'disapprove'])->name('franchiseapproveddriver.disapprove');
    Route::middleware(['permission:view-franchise-driver-profile'])->get('/view-profile/{driver}', [FranchiseDriverController::class, 'viewProfile'])->name('franchiseapproveddriver.viewProfile');
    Route::middleware(['permission:franchise-driver-upload-documents'])->get('/document-upolad', [FranchiseDriverController::class, 'uploadDocument'])->name('franchiseapproveddriver.uploadDocument');  
    Route::get('/check-mobile/{mobile}', [FranchiseDriverController::class, 'checkMobileExists']);
    Route::get('/check-email/{email}', [FranchiseDriverController::class, 'checkEmailExists']);   
    Route::get('/check-mobile/{mobile}/{id}', [FranchiseDriverController::class, 'checkMobileExists'])->name('franchiseapproveddriver.checkMobileExists');
    Route::get('/check-email/{email}/{id}', [FranchiseDriverController::class, 'checkEmailExists'])->name('franchiseapproveddriver.checkEmailExists');
    Route::middleware('remove_empty_query')->get('/list', [FranchiseDriverController::class, 'list'])->name('franchiseapproveddriver.list');
    Route::post('update/decline/reason', [FranchiseDriverController::class, 'UpdateDriverDeclineReason'])->name('franchiseapproveddriver.UpdateDriverDeclineReason');

    Route::middleware(['permission:franchise-driver-upload-documents'])->get('/document/{driver}', [FranchiseDriverController::class, 'franchiseapprovedDriverViewDocument'])->name('franchiseapproveddriver.ViewDocument');
    Route::middleware(['permission:franchise-driver-upload-documents'])->get('/document/list/{driver}', [FranchiseDriverController::class, 'franchisedriverDocumentList'])->name('franchiseapproveddriver.driverDocumentList');
    Route::middleware('remove_empty_query')->get('document/list/{driverId}', [FranchiseDriverController::class, 'documentList'])->name('franchiseapproveddriver.listDocument');

    Route::middleware(['permission:franchise-driver-upload-documents'])->get('/document-upload/{document}/{driverId}', [FranchiseDriverController::class, 'documentUpload'])->name('franchiseapproveddriver.documentUpload');
    Route::post('/document-upload/{document}/{driverId}', [FranchiseDriverController::class, 'documentUploadStore'])->name('franchiseapproveddriver.documentUploadStore');
    Route::post('/document-toggle/{documentId}/{driverId}/{status}', [FranchiseDriverController::class, 'approveDriverDocument'])->name('franchiseapproveddriver.approveDriverDocument');

    Route::get('/update-documents/{driverId}', [FranchiseDriverController::class, 'updateAndApprove']);
     

    Route::delete('/delete/{driver}', [FranchiseDriverController::class, 'destroy']);
    // wallet-history/list
    Route::post('/wallet-add-amount/{driver}', [FranchiseDriverController::class, 'walletAddAmount'])->name('franchiseapproveddriver.addAmount');

    Route::get('/wallet-history/list/{driver}', [FranchiseDriverController::class, 'walletHistoryList'])->name('franchiseapproveddriver.walletHistoryList');
    Route::get('/request/list/{driver}', [FranchiseDriverController::class, 'requestList'])->name('franchiseapproveddrivers.requestList');
    Route::patch('/restore/{id}', [FranchiseDriverController::class, 'restoreUser'])->name('afranchisepproveddrivers.restore');

    Route::get('/documents/{driver}', [FranchiseDriverController::class, 'approveDocumentStatus'])->name('franchiseapproveddriver.approveDocumentStatus');
    Route::get('/franchise-owners', [FranchiseDriverController::class, 'listFranchiseOwners']);

});

// Franchise //
Route::group(['prefix' => 'manage-franchise-owner'], function () {
    Route::get('/', [ManageFranchiseOwnerController::class, 'index'])->name('manage-franchise-owner.index');
    Route::get('/list', [ManageFranchiseOwnerController::class, 'list'])->name('manage-franchise-owner.list');
    Route::get('/create',[ManageFranchiseOwnerController::class, 'create'])->name('manage-franchise-owner.create');
    Route::post('/store', [ManageFranchiseOwnerController::class, 'store'])->name('manage-franchise-owner.store');
    Route::post('/update/{franchise}', [ManageFranchiseOwnerController::class, 'update'])->name('manage-franchise-owner.update');
    Route::get('/edit/{franchise}',[ManageFranchiseOwnerController::class, 'edit'])->name('manage-franchise-owner.edit');
    Route::get('/password/edit/{franchise}', [ManageFranchiseOwnerController::class, 'editPassword'])->name('manage-franchise-owner.password.edit');
    Route::post('/password/update/{franchise}', [ManageFranchiseOwnerController::class, 'updatePasswords'])->name('manage-franchise-owner.password.update');
    Route::delete('/delete/{franchise}', [ManageFranchiseOwnerController::class, 'destroy'])->name('manage-franchise-owner.destroy');
    Route::post('/update-status', [ManageFranchiseOwnerController::class, 'updateStatus'])->name('manage-franchise-owner.updateDocumentStatus');
    Route::get('/view-profile/{franchise}',[ManageFranchiseOwnerController::class,'viewProfile'])->name('manage-franchise-owner.viewProfile');
    Route::get('/document/{franchiseowner}', [ManageFranchiseOwnerController::class, 'document'])->name('managefranchiseowners.document');
    Route::post('/check-email', [ManageFranchiseOwnerController::class, 'checkEmailExists'])->name('managefranchiseowners.checkEmailExists');
    Route::post('/check-mobile', [ManageFranchiseOwnerController::class, 'checkMobileExists'])->name('managefranchiseowners.checkMobileExists');
    // Route::get('/document/list/{franchiseowner}', [ManageFranchiseOwnerController::class, 'listDocument'])->name('managefranchiseowners.listDocument');
    Route::get('/document-upload/{document}/{franchiseownerId}', [ManageFranchiseOwnerController::class, 'documentUpload'])->name('managefranchiseowners.documentUpload');
    Route::post('/document-upload/{document}/{franchiseownerId}', [ManageFranchiseOwnerController::class, 'documentUploadStore'])->name('managefranchiseowners.documentUploadStore');
    Route::get('/document-toggle/{documentId}/{franchiseownerId}/{status}', [ManageFranchiseOwnerController::class, 'approvOwnerDocument'])->name('managefranchiseowners.approveOwnerDocument');
    Route::get('/update/{franchiseownerId}', [ManageFranchiseOwnerController::class, 'updateAndApprove']);
    Route::get('/view-owner-fleet/list/{franchise}', [ManageFranchiseOwnerController::class, 'employeeList'])->name('managefranchiseowners.employeeList');

    Route::get('/document/list/{franchise}', [ManageFranchiseOwnerController::class, 'driverDocumentList'])->name('managefranchiseowners.driverDocumentList');
// wallet-history/list
    Route::post('/wallet-add-amount/{franchise}', [ManageFranchiseOwnerController::class, 'walletAddAmount'])->name('managefranchiseowners.addAmount');

    Route::get('/wallet-history/list/{franchise}', [ManageFranchiseOwnerController::class, 'walletHistoryList'])->name('managefranchiseowners.walletHistoryList');

    Route::get('/withdrawal-history/list/{franchise}', [ManageFranchiseOwnerController::class, 'wtihdrawalHistoryList'])->name('managefranchiseowners.wtihdrawalHistoryList');
    Route::get('/view-owner-driver/list/{franchise}', [ManageFranchiseOwnerController::class, 'driverList'])->name('managefranchiseowners.driverList');
});


//withdrawa request //

Route::group(['prefix' => 'withdrawal-request-franchise', 'middleware' => 'permission:franchise-withdrawal-request'], function () {
    Route::get('/', [ManageFranchiseOwnerController::class, 'WithdrawalRequestFranchiseIndex'])->name('withdrawalrequestfranchise.index');
    Route::middleware('remove_empty_query')->get('/list', [ManageFranchiseOwnerController::class, 'WithdrawalRequestFranchiseList'])->name('withdrawalrequestfranchise.list');   
    Route::get('/view-in-detail/{franchise}', [ManageFranchiseOwnerController::class, 'WithdrawalRequestFranchiseViewDetails'])->name('withdrawalrequestfranchise.ViewDetails');
//updatePaymentStatus
    Route::middleware('remove_empty_query')->get('/amounts/{franchise_id}', [ManageFranchiseOwnerController::class, 'WithdrawalRequestAmountFranchise'])->name('WithdrawalRequestAmountFranchise.list');   
    Route::post('/update-status', [ManageFranchiseOwnerController::class, 'updateFranchisePaymentStatus'])->name('withdrawalrequestFranchise.updateStatus');

});


//pending drivers
Route::group(['prefix' => 'pending-franchise-drivers', 'middleware' => 'permission:view-franchise-pending-drivers'], function () {
    Route::get('/', [FranchiseDriverController::class, 'pendingDriverIndex'])->name('franchisependingdriver.indexIndex');     
});


// franchise withdrawal //
Route::group(['prefix' => 'franchise/withdrawal-request', 'middleware' => 'permission:withdrawal-franchise'], function () {
    Route::get('/', [FranchiseOwnerManagementController::class, 'withdrawalRequest'])->name('franchise.withdrawalRequest');
    Route::get('/list', [FranchiseOwnerManagementController::class, 'withdrawalRequestList'])->name('franchise.withdrawalRequestList');
    Route::get('/payment-method', [FranchiseOwnerManagementController::class, 'listBankInfo'])->name('franchise.listBankInfo');            
    Route::post('update/bankinfo', [FranchiseOwnerManagementController::class,'updateBankinfoNewWeb']);            
    Route::post('/request-for-withdrawal',[FranchiseOwnerManagementController::class,'requestForWithdrawalWeb']);
    Route::get('/wallet/history', [FranchiseOwnerManagementController::class,'walletHistoryWeb']);
});


Route::group(['prefix' => 'franchise/promo-code', 'middleware' => 'permission:manage-franchise-promo'],function(){
    Route::get('/', [FranchisePromoController::class, 'index'])->name('franchisePromo.index');
    Route::get('/list', [FranchisePromoController::class, 'list'])->name('franchisePromo.list');
    Route::get('/create', [FranchisePromoController::class, 'create'])->name('franchisePromo.create');
    Route::post('/store', [FranchisePromoController::class, 'store'])->name('franchisePromo.store');
    Route::get('/edit/{franchisePromo}', [FranchisePromoController::class, 'edit'])->name('franchisePromo.edit');
    Route::post('/update/{franchisePromo}',[FranchisePromoController::class, 'update'])->name('franchisePromo.update');
    Route::delete('/delete/{franchisePromo}', [FranchisePromoController::class, 'destroy'])->name('franchisePromo.destroy');
    Route::post('/update-status', [FranchisePromoController::class, 'updateStatus'])->name('franchisePromo.updateStatus');
    Route::get('/history/{franchisePromo}', [FranchisePromoController::class, 'history'])->name('franchisePromo.history');
    Route::middleware('remove_empty_query')->get('/historyList', [FranchisePromoController::class, 'historyList'])->name('franchisePromo.historyList');

});