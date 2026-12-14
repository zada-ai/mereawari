<?php

namespace Modules\Pharmacy\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\UserWeb\Concerns\RendersPharmacyCustomerPage;
use Modules\Pharmacy\Services\PharmacyCustomerOrderService;
use Modules\Pharmacy\Transformers\PharmacyOrderTransformer;

/**
 * @group Pharmacy-User-Web-Checkout
 *
 * Customer pharmacy website checkout and order history pages (Inertia).
 */
class CheckoutPageController extends Controller
{
    use RendersPharmacyCustomerPage;

    public function __construct(
        private readonly PharmacyCustomerOrderService $orders,
        private readonly PharmacyOrderTransformer $orderTransformer,
    ) {
    }

    /**
     * Render the checkout page. The quote (subtotal, fees, total) is fetched
     * client-side from GET /api/v1/pharmacy/checkout/quote, same as the cart page.
     */
    public function index(): Response
    {
        $walletBalance = (float) (auth()->user()?->userWallet?->amount_balance ?? 0);

        return Inertia::render('pharmacy/user-web/checkout/index', array_merge($this->customerPageProps(), [
            'walletBalance' => $walletBalance,
        ]));
    }

    /**
     * Render the customer order history page.
     */
    public function orderHistory(): Response
    {
        return Inertia::render('pharmacy/user-web/orders/index', $this->customerPageProps());
    }

    /**
     * Render a single order detail page for the authenticated customer.
     */
    public function showOrder(string $orderId): Response
    {
        $order = $this->orders->findForUser(auth()->user(), $orderId);

        return Inertia::render('pharmacy/user-web/orders/show', array_merge($this->customerPageProps(), [
            'order' => $this->orderTransformer->transform($order),
        ]));
    }
}
