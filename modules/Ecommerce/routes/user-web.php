<?php

use Illuminate\Support\Facades\Route;
use Modules\Ecommerce\Http\Controllers\UserWeb\AfterSalesPageController;
use Modules\Ecommerce\Http\Controllers\UserWeb\BrowsePageController;
use Modules\Ecommerce\Http\Controllers\UserWeb\BuyPageController;
use Modules\Ecommerce\Http\Controllers\UserWeb\CustomerAuthPageController;
use Modules\Ecommerce\Http\Controllers\UserWeb\CustomerProfileController;
use Modules\Ecommerce\Http\Controllers\UserWeb\EcommerceCustomerAuthController;
use Modules\Ecommerce\Http\Controllers\UserWeb\HomeController;
use Modules\Ecommerce\Http\Controllers\UserWeb\ProductPageController;
use Modules\Ecommerce\Http\Controllers\UserWeb\SellerPageController;
use Modules\Ecommerce\Http\Controllers\UserWeb\SitemapController;
use Modules\Ecommerce\Http\Controllers\UserWeb\WishlistPageController;

/*
|--------------------------------------------------------------------------
| Marketplace customer website
|--------------------------------------------------------------------------
| Pages are Inertia shells; their data comes from /api/v1/ecommerce/* over the same web session (the customer app's
| pattern). Paths avoid /ecommerce/admin and /ecommerce/store, which belong to the admin and the seller portal.
*/
Route::prefix('ecommerce')
    ->middleware(['web', 'ecommerce_addon', 'ecommerce_user_web_addon'])
    ->group(function () {
        Route::get('/', [HomeController::class, 'index'])->name('ecommerce.user-web.home');

        Route::get('/sitemap.xml', SitemapController::class)->name('ecommerce.user-web.sitemap');

        // Browse (phase 2). Guests can browse; the wishlist page shows its own sign-in prompt.
        Route::get('/categories', [BrowsePageController::class, 'categories'])->name('ecommerce.user-web.categories');
        Route::get('/products', [BrowsePageController::class, 'listing'])->name('ecommerce.user-web.products');
        Route::get('/search', [BrowsePageController::class, 'listing'])->name('ecommerce.user-web.search');
        Route::get('/c/{id}', [BrowsePageController::class, 'category'])->whereNumber('id')->name('ecommerce.user-web.category');
        Route::get('/p/{id}/{slug?}', [ProductPageController::class, 'show'])->whereNumber('id')->name('ecommerce.user-web.product');
        Route::get('/sellers/{id}/{slug?}', [SellerPageController::class, 'show'])->whereNumber('id')->name('ecommerce.user-web.seller');
        Route::get('/wishlist', [WishlistPageController::class, 'index'])->name('ecommerce.user-web.wishlist');

        // Buy (phase 3). The pages ask guests to sign in themselves.
        Route::get('/cart', [BuyPageController::class, 'cart'])->name('ecommerce.user-web.cart');
        Route::get('/checkout', [BuyPageController::class, 'checkout'])->name('ecommerce.user-web.checkout');
        Route::get('/orders/{orderId}/pay', [BuyPageController::class, 'pay'])->whereUuid('orderId')->name('ecommerce.user-web.orders.pay');
        Route::get('/orders/{orderId}/placed', [BuyPageController::class, 'placed'])->whereUuid('orderId')->name('ecommerce.user-web.orders.placed');

        // After-sales (phase 4).
        Route::get('/orders', [AfterSalesPageController::class, 'orders'])->name('ecommerce.user-web.orders');
        Route::get('/orders/{orderId}', [AfterSalesPageController::class, 'order'])->whereUuid('orderId')->name('ecommerce.user-web.orders.show');
        Route::get('/orders/{orderId}/packages/{subOrderId}/track', [AfterSalesPageController::class, 'track'])->whereUuid('orderId')->whereNumber('subOrderId')->name('ecommerce.user-web.orders.track');
        Route::get('/packages/{subOrderId}/returns/new', [AfterSalesPageController::class, 'returnRequest'])->whereNumber('subOrderId')->name('ecommerce.user-web.returns.new');
        Route::get('/returns', [AfterSalesPageController::class, 'returns'])->name('ecommerce.user-web.returns');
        Route::get('/returns/{id}', [AfterSalesPageController::class, 'returnDetail'])->whereNumber('id')->name('ecommerce.user-web.returns.show');
        Route::get('/reviews', [AfterSalesPageController::class, 'reviews'])->name('ecommerce.user-web.reviews');
        Route::get('/reviews/new/{itemId}', [AfterSalesPageController::class, 'writeReview'])->whereNumber('itemId')->name('ecommerce.user-web.reviews.write');

        Route::get('/login', [CustomerAuthPageController::class, 'showLogin'])->name('ecommerce.user-web.login');

        Route::prefix('auth')->group(function () {
            Route::get('/csrf-token', [EcommerceCustomerAuthController::class, 'csrfToken'])->name('ecommerce.user-web.auth.csrf-token');
            Route::post('/send-otp', [EcommerceCustomerAuthController::class, 'sendOtp'])->name('ecommerce.user-web.auth.send-otp');
            Route::post('/verify-otp', [EcommerceCustomerAuthController::class, 'verifyOtp'])->name('ecommerce.user-web.auth.verify-otp');
            Route::post('/validate-mobile', [EcommerceCustomerAuthController::class, 'validateMobile'])->name('ecommerce.user-web.auth.validate-mobile');
            Route::post('/login', [EcommerceCustomerAuthController::class, 'login'])->name('ecommerce.user-web.auth.login');
            Route::post('/register', [EcommerceCustomerAuthController::class, 'register'])->name('ecommerce.user-web.auth.register');
            Route::post('/logout', [EcommerceCustomerAuthController::class, 'logout'])->name('ecommerce.user-web.auth.logout');
        });

        Route::get('/profile', [CustomerProfileController::class, 'show'])->name('ecommerce.user-web.profile');
        Route::post('/profile', [CustomerProfileController::class, 'update'])->name('ecommerce.user-web.profile.update');
    });
