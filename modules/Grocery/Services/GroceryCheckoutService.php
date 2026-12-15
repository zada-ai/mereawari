<?php

namespace Modules\Grocery\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Grocery\Enums\GroceryOrderChannel;
use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Grocery\Enums\GroceryOrderType;
use Modules\Grocery\Enums\GroceryPaymentMethod;
use Modules\Grocery\Models\GroceryOrder;
use Modules\Grocery\Models\GroceryOrderItem;
use Modules\Grocery\Models\GroceryProduct;
use Modules\Grocery\Models\GroceryStore;

/**
 * @group Grocery-Service-Checkout
 *
 * Place customer grocery orders from cart with payment handling. v1 supports cash
 * (COD) and wallet only — no card/UPI online gateway.
 */
class GroceryCheckoutService
{
    public function __construct(
        private readonly GroceryCartService $cartService,
        private readonly GroceryPricingService $pricing,
        private readonly LocationSessionService $location,
        private readonly GroceryPromoCodeService $promoService,
    ) {
    }

    /**
     * @param  array{payment_method: string, notes?: string|null, delivery_lat?: float|null, delivery_lng?: float|null, delivery_address?: string|null, idempotency_key?: string|null, promo_code?: string|null}  $payload
     */
    public function checkout(User $user, array $payload): GroceryOrder
    {
        $idempotencyKey = trim((string) ($payload['idempotency_key'] ?? ''));
        if ($idempotencyKey !== '') {
            $cacheKey = 'grocery_checkout_idemp:'.$user->id.':'.$idempotencyKey;
            $existingId = Cache::get($cacheKey);
            if ($existingId) {
                $existing = GroceryOrder::query()->with(['store', 'items.product', 'user'])->find($existingId);
                if ($existing && (int) $existing->user_id === (int) $user->id) {
                    return $existing;
                }
            }
        }

        $lock = Cache::lock('grocery_checkout_user:'.$user->id, 20);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['cart' => 'Another checkout is already in progress. Please wait a moment.']);
        }

        try {
            return $this->performCheckout($user, $payload, $idempotencyKey);
        } finally {
            optional($lock)->release();
        }
    }

    private function performCheckout(User $user, array $payload, string $idempotencyKey): GroceryOrder
    {
        $paymentMethod = $this->resolvePaymentMethod($payload['payment_method'] ?? '');
        $location = $this->resolveDeliveryLocation($payload);
        $summary = $this->cartService->getCartSummary($user);

        if (! $summary['cart'] || $summary['items']->isEmpty()) {
            throw ValidationException::withMessages(['cart' => 'Your cart is empty.']);
        }

        $cart = $summary['cart'];
        $store = $cart->store;

        if (! $store) {
            throw ValidationException::withMessages(['cart' => 'Store not found for this cart.']);
        }

        $store = GroceryStore::query()->find($store->id) ?? $store;

        if (! $store->approve || ! $store->active) {
            throw ValidationException::withMessages(['cart' => 'This store is not available for orders right now.']);
        }

        if (! app(StoreDiscoveryService::class)->isOpenNow($store)) {
            throw ValidationException::withMessages(['cart' => 'This store is currently closed.']);
        }

        $pricedLines = $this->buildPricedLinesFromCart($summary['items']);
        $totals = $this->pricing->calculateOrderTotals($store, $pricedLines, GroceryOrderType::Delivery, $location);

        $cartLinesForPromo = array_map(static fn (array $line) => [
            'product_id' => $line['product']->id,
            'category_id' => $line['product']->grocery_category_id,
            'line_total' => $line['line_total'],
        ], $pricedLines);

        $promoResult = null;
        if (! empty($payload['promo_code'])) {
            $promoResult = $this->promoService->validate(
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
            throw ValidationException::withMessages(['cart' => 'Minimum order value is '.$minOrder.'.']);
        }

        $order = DB::transaction(function () use ($user, $paymentMethod, $location, $store, $pricedLines, $totals, $payload, $promoResult) {
            $isOnline = $paymentMethod === GroceryPaymentMethod::Online;
            $status = $isOnline ? GroceryOrderStatus::PendingPayment : GroceryOrderStatus::Placed;
            $isPaid = false;

            $order = GroceryOrder::create([
                'user_id' => $user->id,
                'grocery_store_id' => $store->id,
                'order_no' => GroceryOrderService::generateOrderNo(),
                'status' => $status,
                'channel' => GroceryOrderChannel::Online,
                'type' => GroceryOrderType::Delivery,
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
                'payment_method' => $paymentMethod,
                'is_paid' => $isPaid,
                'notes' => $payload['notes'] ?? null,
                'otp' => (string) random_int(1000, 9999),
            ]);

            foreach ($pricedLines as $line) {
                GroceryOrderItem::create([
                    'grocery_order_id' => $order->id,
                    'grocery_product_id' => $line['product']->id,
                    'quantity' => $line['quantity'],
                    'base_price' => $line['unit_price'],
                    'price' => $line['line_total'],
                ]);

                // Decrement stock (best-effort; a locking strategy for concurrent orders is a
                // follow-up — see the deferred items in the architecture plan).
                $line['product']->decrement('stock_qty', $line['quantity']);
            }

            if ($paymentMethod === GroceryPaymentMethod::Wallet) {
                $this->chargeWallet($user, $order, (float) $totals['total']);
                $order->update(['is_paid' => true]);
            }

            if ($promoResult !== null) {
                $this->promoService->redeem(
                    $promoResult['promo_code_id'],
                    $user->id,
                    $order->id,
                    $promoResult['discount_amount']
                );
            }

            $this->cartService->clearCart($user);

            return $order->fresh(['store', 'items.product', 'user']);
        });

        if ($idempotencyKey !== '') {
            Cache::put('grocery_checkout_idemp:'.$user->id.':'.$idempotencyKey, $order->id, now()->addDay());
        }

        if ($order->status === GroceryOrderStatus::Placed) {
            app(GroceryStoreNotificationService::class)->notifyNewOrder($order);
        }

        if ($order->status === GroceryOrderStatus::Placed && $order->store && (bool) ($order->store->auto_accept_orders ?? false)) {
            try {
                $order = app(GroceryOrderService::class)->accept($order->store, (string) $order->id);
            } catch (\Throwable $e) {
                // Store stays in "Placed" for manual accept if auto-accept fails.
            }
        }

        return $order;
    }

    /**
     * @param  array{delivery_lat?: float|null, delivery_lng?: float|null, delivery_address?: string|null}  $payload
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

    private function resolvePaymentMethod(string $method): GroceryPaymentMethod
    {
        return match ($method) {
            'cash' => GroceryPaymentMethod::Cash,
            'wallet' => GroceryPaymentMethod::Wallet,
            'online' => GroceryPaymentMethod::Online,
            default => throw ValidationException::withMessages(['payment_method' => 'Invalid payment method selected.']),
        };
    }

    /**
     * @param  iterable<\Modules\Grocery\Models\GroceryCartItem>  $items
     * @return array<int, array{product: GroceryProduct, quantity: int, unit_price: float, line_total: float}>
     */
    private function buildPricedLinesFromCart(iterable $items): array
    {
        $lines = [];

        foreach ($items as $line) {
            $product = $line->product;
            if (! $product || ! $product->active || ! $product->is_available) {
                throw ValidationException::withMessages(['cart' => 'One or more items in your cart are unavailable. Please update your cart.']);
            }

            if ($product->stock_qty < (int) $line->quantity) {
                throw ValidationException::withMessages(['cart' => "{$product->name} doesn't have enough stock. Please update your cart."]);
            }

            $unitPrice = (float) ($line->unit_price ?? $this->pricing->unitPrice($product));
            $quantity = (int) $line->quantity;

            $lines[] = [
                'product' => $product,
                'quantity' => $quantity,
                'unit_price' => $unitPrice,
                'line_total' => round($unitPrice * $quantity, 2),
            ];
        }

        return $lines;
    }

    private function chargeWallet(User $user, GroceryOrder $order, float $amount): void
    {
        $wallet = UserWallet::firstOrCreate(['user_id' => $user->id]);

        if ($amount > (float) $wallet->amount_balance) {
            throw ValidationException::withMessages(['payment_method' => 'Insufficient wallet balance.']);
        }

        $wallet->amount_balance -= $amount;
        $wallet->amount_spent += $amount;
        $wallet->save();

        UserWalletHistory::create([
            'user_id' => $user->id,
            'amount' => $amount,
            'transaction_id' => $order->id,
            'remarks' => WalletRemarks::GROCERY_ORDER_PAYMENT,
            'is_credit' => false,
        ]);
    }
}
