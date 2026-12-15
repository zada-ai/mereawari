<?php

namespace Modules\FoodDelivery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\UserWeb\Concerns\RendersFoodCustomerPage;
use Modules\FoodDelivery\Services\FoodCancellationFeeDueService;
use Modules\FoodDelivery\Services\FoodCartService;
use Modules\FoodDelivery\Services\FoodCustomerOrderService;
use Modules\FoodDelivery\Transformers\FoodOrderTransformer;

/**
 * @group Food-User-Web-Checkout
 *
 * Customer food website checkout and order history pages (Inertia).
 */
class CheckoutPageController extends Controller
{
    use RendersFoodCustomerPage;

    /**
     * CheckoutPageController constructor.
     *
     * @param FoodCartService $cartService
     * @param FoodCustomerOrderService $orders
     * @param FoodOrderTransformer $orderTransformer
     * @param FoodCancellationFeeDueService $feeDues
     */
    public function __construct(
        private readonly FoodCartService $cartService,
        private readonly FoodCustomerOrderService $orders,
        private readonly FoodOrderTransformer $orderTransformer,
        private readonly FoodCancellationFeeDueService $feeDues,
    ) {}

    /**
     * Render the checkout page with wallet, cart summary, and cash constraints.
     */
    public function index(): Response
    {
        $user = auth()->user();
        $walletBalance = 0.0;
        $constraints = [
            'outstanding_amount' => 0.0,
            'cash_allowed' => true,
            'cash_block_message' => null,
        ];

        if ($user) {
            $wallet = $user->userWallet;
            $walletBalance = (float) ($wallet?->amount_balance ?? 0);
            $this->feeDues->settleFromWallet($user);
            $constraints = $this->feeDues->paymentConstraints($user);
            $walletBalance = (float) ($user->fresh()?->userWallet?->amount_balance ?? $walletBalance);
        }

        $summary = $user ? $this->cartService->getCartSummary($user) : ['subtotal' => 0, 'item_count' => 0];

        return Inertia::render('food-delivery/user-web/checkout/index', array_merge($this->customerPageProps(), [
            'walletBalance' => $walletBalance,
            'cartSubtotal' => $summary['subtotal'] ?? 0,
            'cartItemCount' => $summary['item_count'] ?? 0,
            'cancellationFeeDue' => $constraints['outstanding_amount'],
            'cashAllowed' => $constraints['cash_allowed'],
            'cashBlockMessage' => $constraints['cash_block_message'],
        ]));
    }

    /**
     * Render the customer order history page.
     */
    public function orderHistory(): Response
    {
        return Inertia::render('food-delivery/user-web/orders/index', $this->customerPageProps());
    }

    /**
     * Render a single order detail page for the authenticated customer.
     */
    public function showOrder(string $orderId): Response
    {
        $order = $this->orders->findForUser(auth()->user(), $orderId);

        return Inertia::render('food-delivery/user-web/orders/show', array_merge($this->customerPageProps(), [
            'order' => $this->orderTransformer->transform($order),
            'successMessage' => session('successMessage'),
        ]));
    }

    /**
     * Render the payment-success order view (delegates to showOrder).
     */
    public function paymentSuccess(string $orderId): Response
    {
        return $this->showOrder($orderId);
    }
}
