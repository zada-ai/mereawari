<?php

namespace Modules\FoodDelivery\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Base\Constants\Taxi\PaymentType;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Modules\FoodDelivery\Enums\FoodOrderChannel;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Enums\FoodOrderType;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodOrderItem;
use Modules\FoodDelivery\Models\MenuItem;
use Modules\FoodDelivery\Services\FoodPromoCodeService;

/**
 * @group Food-Service-Checkout
 *
 * Place customer food orders from cart (API / user-web) with payment and promo handling.
 */
class FoodCheckoutService
{
    /**
     * FoodCheckoutService constructor.
     *
     * @param FoodCartService $cartService
     * @param MenuPricingService $pricing
     * @param LocationSessionService $location
     * @param FoodCancellationFeeDueService $feeDues
     */
    public function __construct(
        private readonly FoodCartService $cartService,
        private readonly MenuPricingService $pricing,
        private readonly LocationSessionService $location,
        private readonly FoodCancellationFeeDueService $feeDues,
    ) {}

    /**
     * Create an order from the user's cart (idempotent when key provided).
     *
     * @param  array{
     *   payment_method: string,
     *   notes?: string|null,
     *   delivery_lat?: float|null,
     *   delivery_lng?: float|null,
     *   delivery_address?: string|null,
     *   promo_code?: string|null
     * }  $payload
     */
    public function checkout(User $user, array $payload): FoodOrder
    {
        $idempotencyKey = trim((string) ($payload['idempotency_key'] ?? ''));
        if ($idempotencyKey !== '') {
            $cacheKey = 'food_checkout_idemp:'.$user->id.':'.$idempotencyKey;
            $existingId = Cache::get($cacheKey);
            if ($existingId) {
                $existing = FoodOrder::query()
                    ->with(['store', 'items.menuItem', 'user'])
                    ->find($existingId);
                if ($existing && (int) $existing->user_id === (int) $user->id) {
                    return $existing;
                }
            }
        }

        $lock = Cache::lock('food_checkout_user:'.$user->id, 20);
        if (! $lock->get()) {
            throw ValidationException::withMessages([
                'cart' => 'Another checkout is already in progress. Please wait a moment.',
            ]);
        }

        try {
            return $this->performCheckout($user, $payload, $idempotencyKey);
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * Core checkout under user lock: validate store/cart, charge, notify.
     *
     * @param  array{
     *   payment_method: string,
     *   notes?: string|null,
     *   delivery_lat?: float|null,
     *   delivery_lng?: float|null,
     *   delivery_address?: string|null,
     *   promo_code?: string|null,
     *   idempotency_key?: string|null
     * }  $payload
     */
    private function performCheckout(User $user, array $payload, string $idempotencyKey): FoodOrder
    {
        $paymentMethod = $this->resolvePaymentMethod($payload['payment_method'] ?? '');
        $location = $this->resolveDeliveryLocation($payload);
        $summary = $this->cartService->getCartSummary($user);

        if (! $summary['cart'] || $summary['items']->isEmpty()) {
            throw ValidationException::withMessages([
                'cart' => 'Your cart is empty.',
            ]);
        }

        $cart = $summary['cart'];
        $store = $cart->store;

        if (! $store) {
            throw ValidationException::withMessages([
                'cart' => 'Restaurant not found for this cart.',
            ]);
        }

        // Always read the latest store profile (min order, fees, etc.).
        $store = \Modules\FoodDelivery\Models\FoodStore::query()->find($store->id) ?? $store;

        if (! $store->approve || ! $store->active) {
            throw ValidationException::withMessages([
                'cart' => 'This restaurant is not available for orders right now.',
            ]);
        }

        if (! app(StoreDiscoveryService::class)->isOpenNow($store)) {
            throw ValidationException::withMessages([
                'cart' => 'This restaurant is currently closed.',
            ]);
        }

        $pricedLines = $this->buildPricedLinesFromCart($summary['items']);
        $totals = $this->pricing->calculateOrderTotals($store, $pricedLines, FoodOrderType::Delivery, $location);

        // Apply promo code discount if provided.
        $promoResult = null;
        if (! empty($payload['promo_code'])) {
            // Build cart lines for item-scope validation (menu_item_id, category_id, line_total).
            $cartLinesForPromo = array_map(fn ($line) => [
                'menu_item_id' => (int) $line['menu_item']->id,
                'category_id'  => (int) ($line['menu_item']->food_menu_category_id ?? 0),
                'line_total'   => (float) $line['line_total'],
            ], $pricedLines);

            $promoResult = app(FoodPromoCodeService::class)->validate(
                $payload['promo_code'],
                $user->id,
                $store->id,
                $totals['subtotal'],
                $cartLinesForPromo
            );
            $totals['discount'] = $promoResult['discount_amount'];
            $totals['total'] = round($totals['total'] - $promoResult['discount_amount'], 2);
        }

        $minOrder = $store->resolvedMinimumOrderValue();
        if ($minOrder > 0 && $totals['subtotal'] < $minOrder) {
            throw ValidationException::withMessages([
                'cart' => 'Minimum order value is '.$minOrder.'.',
            ]);
        }

        if ($paymentMethod === PaymentType::CASH) {
            $this->feeDues->assertCashAllowed($user);
        }

        // Clear unpaid cancellation fees before taking a new wallet payment.
        if ($paymentMethod === PaymentType::WALLET) {
            $this->feeDues->settleFromWallet($user);
            $outstanding = $this->feeDues->outstandingAmount((int) $user->id);
            if ($outstanding > 0) {
                throw ValidationException::withMessages([
                    'payment_method' => sprintf(
                        'Add at least %s to your wallet to clear your cancellation fee before placing this order.',
                        number_format($outstanding, 2, '.', '')
                    ),
                ]);
            }
        }

        $order = DB::transaction(function () use ($user, $paymentMethod, $location, $cart, $store, $pricedLines, $totals, $payload, $promoResult) {
            $isOnline = $paymentMethod === PaymentType::CARD;
            $status = $isOnline ? FoodOrderStatus::PendingPayment : FoodOrderStatus::Placed;
            $isPaid = false;

            $order = FoodOrder::create([
                'user_id' => $user->id,
                'food_store_id' => $store->id,
                'order_no' => FoodOrderService::generateOrderNo(),
                'status' => $status,
                'order_channel' => FoodOrderChannel::Online,
                'order_type' => FoodOrderType::Delivery,
                'delivery_lat' => $location['lat'],
                'delivery_lng' => $location['lng'],
                'delivery_address' => $location['address'] ?? null,
                'base_price' => $totals['subtotal'],
                'total_price' => $totals['total'],
                'delivery_fee' => $totals['delivery_fee'],
                'service_tax' => $totals['service_tax'],
                'convenience_fee' => $totals['convenience_fee'],
                'discount' => $totals['discount'],
                'store_price' => $totals['store_price'],
                'payment_opt' => $paymentMethod,
                'is_paid' => $isPaid,
                'notes' => $payload['notes'] ?? null,
                'otp' => (string) random_int(1000, 9999),
            ]);

            foreach ($pricedLines as $line) {
                FoodOrderItem::create([
                    'food_order_id' => $order->id,
                    'food_menu_item_id' => $line['menu_item']->id,
                    'quantity' => $line['quantity'],
                    'base_price' => $line['unit_price'],
                    'price' => $line['line_total'],
                    'variations' => $line['variations'],
                ]);
            }

            if ($paymentMethod === PaymentType::WALLET) {
                $this->chargeWallet($user, $order, (float) $totals['total']);
                $order->update(['is_paid' => true]);
            }

            // Record promo usage after successful order creation.
            if ($promoResult !== null) {
                app(FoodPromoCodeService::class)->redeem(
                    $promoResult['promo_code_id'],
                    $user->id,
                    $order->id,
                    $promoResult['discount_amount']
                );
            }

            $this->cartService->clearCart($user);

            return $order->fresh(['store', 'items.menuItem', 'user']);
        });

        if ($idempotencyKey !== '') {
            Cache::put(
                'food_checkout_idemp:'.$user->id.':'.$idempotencyKey,
                $order->id,
                now()->addDay()
            );
        }

        if ($order->status === FoodOrderStatus::Placed) {
            if ($order->store && (bool) ($order->store->auto_accept_orders ?? false)) {
                try {
                    $order = app(FoodOrderService::class)->accept($order->store, (string) $order->id);
                } catch (\Throwable $e) {
                    Log::warning('Food auto-accept on checkout failed', [
                        'order_id' => $order->id,
                        'error' => $e->getMessage(),
                    ]);
                    app(FoodStoreNotificationService::class)->notifyNewOrder($order);
                    app(FoodCustomerNotificationService::class)->notifyOrderPlaced($order);
                }
            } else {
                app(FoodStoreNotificationService::class)->notifyNewOrder($order);
                app(FoodCustomerNotificationService::class)->notifyOrderPlaced($order);
            }
        } elseif ($order->status === FoodOrderStatus::PendingPayment) {
            app(FoodCustomerNotificationService::class)->notifyPendingPayment($order);
        }

        return $order;
    }

    /**
     * Prefer payload coords; otherwise require session/header location.
     *
     * @param  array{
     *   delivery_lat?: float|null,
     *   delivery_lng?: float|null,
     *   delivery_address?: string|null
     * }  $payload
     * @return array{lat: float, lng: float, address?: ?string}
     */
    private function resolveDeliveryLocation(array $payload): array
    {
        if (isset($payload['delivery_lat'], $payload['delivery_lng'])) {
            return [
                'lat' => (float) $payload['delivery_lat'],
                'lng' => (float) $payload['delivery_lng'],
                'address' => $payload['delivery_address'] ?? null,
            ];
        }

        return $this->location->requireLocation();
    }

    /** Map cash/wallet/online strings to PaymentType constants. */
    private function resolvePaymentMethod(string $method): int
    {
        return match ($method) {
            'cash' => PaymentType::CASH,
            'wallet' => PaymentType::WALLET,
            'online' => PaymentType::CARD,
            default => throw ValidationException::withMessages([
                'payment_method' => 'Invalid payment method selected.',
            ]),
        };
    }

    /**
     * Build priced order lines from cart items; fail if any item is unavailable.
     *
     * @param  iterable<\Modules\FoodDelivery\Models\FoodCartItem>  $items
     * @return array<int, array{
     *   menu_item: MenuItem,
     *   quantity: int,
     *   variations: array,
     *   unit_price: float,
     *   line_total: float
     * }>
     */
    private function buildPricedLinesFromCart(iterable $items): array
    {
        $lines = [];

        foreach ($items as $line) {
            $menuItem = $line->menuItem;
            if (! $menuItem || ! $menuItem->active || ! $menuItem->is_available) {
                throw ValidationException::withMessages([
                    'cart' => 'One or more items in your cart are unavailable. Please update your cart.',
                ]);
            }
            $variations = $line->variations ?? [];
            $unitPrice = (float) ($line->unit_price ?? $this->pricing->calculateUnitPrice($menuItem, $variations));
            $quantity = (int) $line->quantity;

            $lines[] = [
                'menu_item' => $menuItem,
                'quantity' => $quantity,
                'variations' => $variations,
                'unit_price' => $unitPrice,
                'line_total' => round($unitPrice * $quantity, 2),
            ];
        }

        return $lines;
    }

    /** Debit user wallet for the order total and write wallet history. */
    private function chargeWallet(User $user, FoodOrder $order, float $amount): void
    {
        $wallet = UserWallet::firstOrCreate(['user_id' => $user->id]);

        if ($amount > (float) $wallet->amount_balance) {
            throw ValidationException::withMessages([
                'payment_method' => 'Insufficient wallet balance.',
            ]);
        }

        $wallet->amount_balance -= $amount;
        $wallet->amount_spent += $amount;
        $wallet->save();

        UserWalletHistory::create([
            'user_id' => $user->id,
            'amount' => $amount,
            'transaction_id' => $order->id,
            'remarks' => WalletRemarks::FOOD_ORDER_PAYMENT,
            'is_credit' => false,
        ]);
    }
}
