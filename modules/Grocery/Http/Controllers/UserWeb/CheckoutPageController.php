<?php

namespace Modules\Grocery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Http\Controllers\UserWeb\Concerns\RendersGroceryCustomerPage;
use Modules\Grocery\Services\GroceryCustomerOrderService;
use Modules\Grocery\Transformers\GroceryOrderTransformer;

/**
 * @group Grocery-User-Web-Checkout
 *
 * Customer grocery website checkout and order history pages (Inertia).
 */
class CheckoutPageController extends Controller
{
    use RendersGroceryCustomerPage;

    public function __construct(
        private readonly GroceryCustomerOrderService $orders,
        private readonly GroceryOrderTransformer $orderTransformer,
    ) {
    }

    /**
     * Render the checkout page. The quote (subtotal, fees, total) is fetched
     * client-side from GET /api/v1/grocery/checkout/quote, same as the cart page.
     */
    public function index(): Response
    {
        $walletBalance = (float) (auth()->user()?->userWallet?->amount_balance ?? 0);

        return Inertia::render('grocery/user-web/checkout/index', array_merge($this->customerPageProps(), [
            'walletBalance' => $walletBalance,
        ]));
    }

    /**
     * Render the customer order history page.
     */
    public function orderHistory(): Response
    {
        return Inertia::render('grocery/user-web/orders/index', $this->customerPageProps());
    }

    /**
     * Render a single order detail page for the authenticated customer.
     */
    public function showOrder(string $orderId): Response
    {
        $order = $this->orders->findForUser(auth()->user(), $orderId);

        return Inertia::render('grocery/user-web/orders/show', array_merge($this->customerPageProps(), [
            'order' => $this->orderTransformer->transform($order),
        ]));
    }
}
