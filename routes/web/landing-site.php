<?php

use App\Http\Controllers\LandingAreaController;
use App\Http\Controllers\LandingApplicationController;
use App\Http\Controllers\LandingApplyController;
use App\Http\Controllers\LandingNewsletterController;
use App\Http\Controllers\LandingSeoController;
use App\Http\Controllers\LandingSubscriberController;
use App\Http\Controllers\LandingHomeController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\SingleLandingPageController;
use App\Http\Controllers\SinglePageLandingHeaderController;
use App\Http\Controllers\LandingLegalController;
use App\Http\Controllers\LandingModuleController;
use App\Http\Controllers\LandingPageController;
use App\Http\Controllers\LandingSectionController;
use App\Http\Controllers\LandingTranslateController;

// Public landing site (single page)
Route::get('/', [LandingHomeController::class, 'homepage'])->name('landing.index');
Route::get('/sitemap.xml', [LandingSeoController::class, 'sitemap'])->name('landing.sitemap');
Route::get('/privacy', [LandingLegalController::class, 'show'])->defaults('slug', 'privacy')->name('landing.privacy');
Route::get('/compliance', [LandingLegalController::class, 'show'])->defaults('slug', 'compliance')->name('landing.compliance');
Route::get('/terms', [LandingLegalController::class, 'show'])->defaults('slug', 'terms')->name('landing.terms');
Route::get('/refund-policy', [LandingLegalController::class, 'show'])->defaults('slug', 'refund-policy')->name('landing.refund');
Route::get('/shipping-policy', [LandingLegalController::class, 'show'])->defaults('slug', 'shipping-policy')->name('landing.shipping');
Route::get('/cancellation-policy', [LandingLegalController::class, 'show'])->defaults('slug', 'cancellation-policy')->name('landing.cancellation');

// Seller and delivery partner applications, and the newsletter signup
Route::get('/apply/{type}', [LandingApplyController::class, 'show'])->whereIn('type', ['vendor', 'rider'])->name('landing.apply');
Route::post('/apply/{type}', [LandingApplyController::class, 'store'])->whereIn('type', ['vendor', 'rider'])->middleware('throttle:5,10')->name('landing.apply.store');
Route::post('/landing/newsletter', [LandingNewsletterController::class, 'subscribe'])->middleware('throttle:6,1')->name('landing.newsletter');

Route::post('/landing/check-area', [LandingAreaController::class, 'check'])->middleware('throttle:30,1')->name('landing.check_area');

// single landing page
Route::group(['prefix' => 'single-landing-page', 'middleware' => 'permission:single_landing_page'], function () {
    Route::get('/', [SingleLandingPageController::class, 'index'])->name('singlelandingpage.index');
    Route::get('/list', [SingleLandingPageController::class, 'list'])->name('singlelandingpage.list');
    Route::get('/create', [SingleLandingPageController::class, 'create'])->name('singlelandingpage.create');
    Route::post('/store', [SingleLandingPageController::class, 'store'])->name('singlelandingpage.store');
    Route::get('/edit/{id}', [SingleLandingPageController::class, 'edit'])->name('singlelandingpage.edit');
    Route::post('/update/{singlelandingpage}', [SingleLandingPageController::class, 'update'])->name('singlelandingpage.update');
    Route::delete('/delete/{singlelandingpage}', [SingleLandingPageController::class, 'destroy'])->name('singlelandingpage.delete');
});
// single landing page
Route::group(['prefix' => 'single-landing-page'], function () {
    Route::post('/contactmessage', [SingleLandingPageController::class, 'contact_message'])->middleware('throttle:5,10')->name('singlelandingpage.contactmessage');
});

// single-landingsite-Header-Footer 
Route::group(['prefix' => 'single-landing-header-footer', 'middleware' => 'permission:single_header_footer'], function () {
    Route::get('/', [SinglePageLandingHeaderController::class, 'home'])->name('single_landing_header.index');
    Route::get('/list', [SinglePageLandingHeaderController::class, 'list'])->name('single_landing_header.list');
    Route::get('/create', [SinglePageLandingHeaderController::class, 'create'])->name('single_landing_header.create');
    Route::post('/store', [SinglePageLandingHeaderController::class, 'store'])->name('single_landing_header.store');
    Route::get('/edit/{id}', [SinglePageLandingHeaderController::class, 'edit'])->name('single_landing_header.edit');
    Route::post('/update/{singlelandingHeader}', [SinglePageLandingHeaderController::class, 'update'])->name('single_landing_header.update');
    Route::delete('/delete/{singlelandingHeader}', [SinglePageLandingHeaderController::class, 'destroy'])->name('single_landing_header.delete');
    Route::get('/get-color-settings', [SinglePageLandingHeaderController::class, 'getColorSettings']);
    Route::post('/update-color-settings', [SinglePageLandingHeaderController::class, 'updateColorSettings']);
});


// Landing CMS: module cards, legal pages and AI translate (same permission as the single landing page)
Route::group(['prefix' => 'landing-modules', 'middleware' => 'permission:single_landing_page'], function () {
    Route::get('/', [LandingModuleController::class, 'index'])->name('landing_modules.index');
    Route::get('/list', [LandingModuleController::class, 'list'])->name('landing_modules.list');
    Route::get('/edit/{id}', [LandingModuleController::class, 'edit'])->name('landing_modules.edit');
    Route::post('/update/{id}', [LandingModuleController::class, 'update'])->name('landing_modules.update');
    Route::post('/toggle/{id}', [LandingModuleController::class, 'toggle'])->name('landing_modules.toggle');
    Route::post('/reorder', [LandingModuleController::class, 'reorder'])->name('landing_modules.reorder');
});

Route::group(['prefix' => 'landing-legal-pages', 'middleware' => 'permission:single_landing_page'], function () {
    Route::get('/', [LandingPageController::class, 'index'])->name('landing_pages.index');
    Route::get('/list', [LandingPageController::class, 'list'])->name('landing_pages.list');
    Route::get('/edit/{id}', [LandingPageController::class, 'edit'])->name('landing_pages.edit');
    Route::post('/update/{id}', [LandingPageController::class, 'update'])->name('landing_pages.update');
});

Route::post('/landing-cms/translate', [LandingTranslateController::class, 'translate'])
    ->middleware('permission:single_landing_page')
    ->name('landing_cms.translate');

Route::group(['prefix' => 'landing-sections', 'middleware' => 'permission:single_landing_page'], function () {
    Route::get('/', [LandingSectionController::class, 'index'])->name('landing_sections.index');
    Route::get('/list', [LandingSectionController::class, 'list'])->name('landing_sections.list');
    Route::get('/edit/{id}', [LandingSectionController::class, 'edit'])->name('landing_sections.edit');
    Route::post('/update/{id}', [LandingSectionController::class, 'update'])->name('landing_sections.update');
    Route::post('/toggle/{id}', [LandingSectionController::class, 'toggle'])->name('landing_sections.toggle');
    Route::post('/reorder', [LandingSectionController::class, 'reorder'])->name('landing_sections.reorder');
});

Route::group(['prefix' => 'landing-applications', 'middleware' => 'permission:single_landing_page'], function () {
    Route::get('/', [LandingApplicationController::class, 'index'])->name('landing_applications.index');
    Route::get('/list', [LandingApplicationController::class, 'list'])->name('landing_applications.list');
    Route::get('/export', [LandingApplicationController::class, 'export'])->name('landing_applications.export');
    Route::post('/update/{id}', [LandingApplicationController::class, 'update'])->name('landing_applications.update');
    Route::delete('/delete/{id}', [LandingApplicationController::class, 'destroy'])->name('landing_applications.delete');
});

Route::group(['prefix' => 'landing-newsletter', 'middleware' => 'permission:single_landing_page'], function () {
    Route::get('/', [LandingSubscriberController::class, 'index'])->name('landing_newsletter.index');
    Route::get('/list', [LandingSubscriberController::class, 'list'])->name('landing_newsletter.list');
    Route::get('/export', [LandingSubscriberController::class, 'export'])->name('landing_newsletter.export');
    Route::post('/toggle/{id}', [LandingSubscriberController::class, 'toggle'])->name('landing_newsletter.toggle');
    Route::delete('/delete/{id}', [LandingSubscriberController::class, 'destroy'])->name('landing_newsletter.delete');
});
