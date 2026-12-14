<?php

namespace Modules\Ecommerce\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\UserWeb\Concerns\RendersEcommerceCustomerPage;

/**
 * @group Ecommerce-User-Web-Buy
 *
 * Cart, checkout, payment and "order placed" shells. All money and rules come from /api/v1/ecommerce/*; these pages
 * are private (noindex) and the page asks the customer to sign in itself, as the app does.
 */
class BuyPageController extends Controller
{
    use RendersEcommerceCustomerPage;

    public function cart(): Response
    {
        return $this->renderPage('ecommerce/user-web/cart/index', [], null, 'Cart');
    }

    public function checkout(): Response
    {
        // The wallet balance only decides whether the wallet option is offered; the server re-checks it when the order is placed.
        $balance = auth()->check() ? (float) (auth()->user()->userWallet?->amount_balance ?? 0) : null;

        return $this->renderPage('ecommerce/user-web/checkout/index', [
            'walletBalance' => $balance,
            'profile' => auth()->check() ? ['name' => (string) auth()->user()->name, 'phone' => (string) auth()->user()->mobile] : null,
        ], null, 'Checkout');
    }

    public function pay(string $orderId): Response
    {
        return $this->renderPage('ecommerce/user-web/orders/pay', ['orderId' => $orderId], null, 'Payment');
    }

    public function placed(string $orderId): Response
    {
        return $this->renderPage('ecommerce/user-web/orders/placed', ['orderId' => $orderId], null, 'Order placed');
    }
}
