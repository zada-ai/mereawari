<?php

use Illuminate\Support\Facades\Route;
use Modules\Ecommerce\Http\Controllers\Api\StatusController;
use Modules\Ecommerce\Http\Controllers\Api\V1\CartController;
use Modules\Ecommerce\Http\Controllers\Api\V1\WishlistController;
use Modules\Ecommerce\Http\Controllers\Api\V1\CheckoutController;
use Modules\Ecommerce\Http\Controllers\Api\V1\HomeController;
use Modules\Ecommerce\Http\Controllers\Api\V1\LocationController;
use Modules\Ecommerce\Http\Controllers\Api\V1\OrderController;
use Modules\Ecommerce\Http\Controllers\Api\V1\ReturnController;
use Modules\Ecommerce\Http\Controllers\Api\V1\ReviewController;
use Modules\Ecommerce\Http\Controllers\Api\V1\ProductController;

/*
|--------------------------------------------------------------------------
| Ecommerce JSON API (customer)
|--------------------------------------------------------------------------
|
| Paths under api/v1/ecommerce/* so VerifyCsrfToken::$except api/* applies.
| Browse endpoints are public (they need a delivery location: X-Ecommerce-Lat /
| X-Ecommerce-Lng headers or POST /location); the cart needs a signed-in customer.
| Checkout and orders follow.
*/
Route::prefix('api/v1/ecommerce')
    ->middleware(['web', 'ecommerce_addon', 'throttle:ecommerce-browse'])
    ->group(function () {
        Route::get('/status', StatusController::class)->name('ecommerce.api.status');

        Route::post('/location', [LocationController::class, 'store'])->name('ecommerce.api.location.store');
        Route::get('/location', [LocationController::class, 'show'])->name('ecommerce.api.location.show');

        Route::get('/home', HomeController::class)->name('ecommerce.api.home');
        Route::get('/filters', [ProductController::class, 'filters'])->name('ecommerce.api.filters');
        Route::get('/products/suggest', [ProductController::class, 'suggest'])->middleware('throttle:ecommerce-search')->name('ecommerce.api.products.suggest');
        Route::get('/products', [ProductController::class, 'index'])->middleware('throttle:ecommerce-search')->name('ecommerce.api.products.index');
        Route::get('/sellers/{id}', [ProductController::class, 'seller'])->whereNumber('id')->name('ecommerce.api.sellers.show');
        Route::get('/products/{id}', [ProductController::class, 'show'])->whereNumber('id')->name('ecommerce.api.products.show');
        Route::get('/products/{id}/delivery', [ProductController::class, 'delivery'])->whereNumber('id')->middleware('throttle:ecommerce-quote')->name('ecommerce.api.products.delivery');
        Route::get('/products/{id}/related', [ProductController::class, 'related'])->whereNumber('id')->middleware('throttle:ecommerce-browse')->name('ecommerce.api.products.related');
        Route::get('/products/{id}/reviews', [ReviewController::class, 'index'])->whereNumber('id')->name('ecommerce.api.products.reviews');
        Route::get('/products/{id}/questions', [ReviewController::class, 'questions'])->whereNumber('id')->name('ecommerce.api.products.questions');

        Route::middleware(['auth:sanctum'])->group(function () {
            Route::get('/cart', [CartController::class, 'show'])->name('ecommerce.api.cart.show');
            Route::post('/cart/items', [CartController::class, 'storeItem'])->middleware('throttle:ecommerce-cart')->name('ecommerce.api.cart.items.store');
            Route::patch('/cart/items/{id}', [CartController::class, 'updateItem'])->whereNumber('id')->middleware('throttle:ecommerce-cart')->name('ecommerce.api.cart.items.update');
            Route::delete('/cart/items/{id}', [CartController::class, 'destroyItem'])->whereNumber('id')->middleware('throttle:ecommerce-cart')->name('ecommerce.api.cart.items.destroy');
            Route::post('/cart/clear', [CartController::class, 'clear'])->middleware('throttle:ecommerce-cart')->name('ecommerce.api.cart.clear');
            Route::get('/cart/offers', [CartController::class, 'offers'])->middleware('throttle:ecommerce-quote')->name('ecommerce.api.cart.offers');
            Route::post('/cart/promo', [CartController::class, 'applyPromo'])->middleware('throttle:ecommerce-quote')->name('ecommerce.api.cart.promo.apply');
            Route::delete('/cart/promo', [CartController::class, 'removePromo'])->middleware('throttle:ecommerce-cart')->name('ecommerce.api.cart.promo.remove');
            Route::get('/cart/related', [CartController::class, 'related'])->middleware('throttle:ecommerce-browse')->name('ecommerce.api.cart.related');
            Route::post('/cart/refresh-prices', [CartController::class, 'refreshPrices'])->middleware('throttle:ecommerce-cart')->name('ecommerce.api.cart.refresh-prices');

            Route::get('/wishlist', [WishlistController::class, 'index'])->middleware('throttle:ecommerce-browse')->name('ecommerce.api.wishlist.index');
            Route::get('/wishlist/ids', [WishlistController::class, 'ids'])->middleware('throttle:ecommerce-browse')->name('ecommerce.api.wishlist.ids');
            Route::post('/wishlist', [WishlistController::class, 'store'])->middleware('throttle:ecommerce-cart')->name('ecommerce.api.wishlist.store');
            Route::delete('/wishlist/{productId}', [WishlistController::class, 'destroy'])->whereNumber('productId')->middleware('throttle:ecommerce-cart')->name('ecommerce.api.wishlist.destroy');
            Route::post('/wishlist/move-to-cart', [WishlistController::class, 'moveToCart'])->middleware('throttle:ecommerce-cart')->name('ecommerce.api.wishlist.move');

            Route::get('/checkout/quote', [CheckoutController::class, 'quote'])->middleware('throttle:ecommerce-quote')->name('ecommerce.api.checkout.quote');
            Route::get('/checkout/promos', [CheckoutController::class, 'promos'])->middleware('throttle:ecommerce-quote')->name('ecommerce.api.checkout.promos');
            Route::post('/checkout', [CheckoutController::class, 'store'])->middleware('throttle:ecommerce-checkout')->name('ecommerce.api.checkout.store');

            Route::get('/reviews/eligible', [ReviewController::class, 'eligible'])->name('ecommerce.api.reviews.eligible');
            Route::get('/reviews/mine', [ReviewController::class, 'mine'])->name('ecommerce.api.reviews.mine');
            Route::post('/order-items/{itemId}/review', [ReviewController::class, 'store'])->whereNumber('itemId')->middleware('throttle:ecommerce-return')->name('ecommerce.api.reviews.store');
            Route::put('/reviews/{id}', [ReviewController::class, 'update'])->whereNumber('id')->name('ecommerce.api.reviews.update');
            Route::delete('/reviews/{id}', [ReviewController::class, 'destroy'])->whereNumber('id')->name('ecommerce.api.reviews.destroy');
            Route::post('/reviews/{id}/report', [ReviewController::class, 'report'])->whereNumber('id')->middleware('throttle:ecommerce-return')->name('ecommerce.api.reviews.report');
            Route::post('/products/{id}/questions', [ReviewController::class, 'ask'])->whereNumber('id')->middleware('throttle:ecommerce-return')->name('ecommerce.api.questions.store');
            Route::get('/payment-gateways', [CheckoutController::class, 'paymentGateways'])->name('ecommerce.api.payment-gateways');
            Route::get('/orders', [OrderController::class, 'index'])->name('ecommerce.api.orders.index');
            Route::get('/orders/{id}', [OrderController::class, 'show'])->whereUuid('id')->name('ecommerce.api.orders.show');
            Route::post('/orders/{id}/cancel-unpaid', [OrderController::class, 'cancelUnpaid'])->whereUuid('id')->name('ecommerce.api.orders.cancel-unpaid');
            Route::get('/sub-orders/{subOrderId}/return-options', [ReturnController::class, 'options'])->whereNumber('subOrderId')->name('ecommerce.api.returns.options');
            Route::post('/sub-orders/{subOrderId}/returns/quote', [ReturnController::class, 'quote'])->whereNumber('subOrderId')->middleware('throttle:ecommerce-quote')->name('ecommerce.api.returns.quote');
            Route::post('/sub-orders/{subOrderId}/returns', [ReturnController::class, 'store'])->whereNumber('subOrderId')->middleware('throttle:ecommerce-return')->name('ecommerce.api.returns.store');
            Route::get('/returns', [ReturnController::class, 'index'])->name('ecommerce.api.returns.index');
            Route::get('/returns/{id}', [ReturnController::class, 'show'])->whereNumber('id')->name('ecommerce.api.returns.show');
            Route::post('/returns/{id}/cancel', [ReturnController::class, 'cancel'])->whereNumber('id')->name('ecommerce.api.returns.cancel');
            Route::post('/returns/{id}/appeal', [ReturnController::class, 'appeal'])->whereNumber('id')->name('ecommerce.api.returns.appeal');
            Route::get('/orders/{id}/sub-orders/{subOrderId}/tracking', [OrderController::class, 'tracking'])->whereUuid('id')->whereNumber('subOrderId')->name('ecommerce.api.orders.sub-orders.tracking');
            Route::post('/orders/{id}/buy-again', [OrderController::class, 'buyAgain'])->whereUuid('id')->name('ecommerce.api.orders.buy-again');
            Route::get('/orders/{id}/invoice-link', [OrderController::class, 'invoiceLink'])->whereUuid('id')->name('ecommerce.api.orders.invoice-link');
            Route::post('/orders/{id}/sub-orders/{subOrderId}/delivery-rating', [OrderController::class, 'rateDelivery'])->whereUuid('id')->whereNumber('subOrderId')->name('ecommerce.api.orders.delivery-rating');
            Route::get('/orders/{id}/sub-orders/{subOrderId}/cancel-quote', [OrderController::class, 'cancelQuote'])->whereUuid('id')->whereNumber('subOrderId')->name('ecommerce.api.orders.sub-orders.cancel-quote');
            Route::post('/orders/{id}/sub-orders/{subOrderId}/cancel', [OrderController::class, 'cancelSubOrder'])->whereUuid('id')->whereNumber('subOrderId')->name('ecommerce.api.orders.sub-orders.cancel');
        });
    });
