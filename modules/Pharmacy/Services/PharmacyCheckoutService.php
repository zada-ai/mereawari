<?php

namespace Modules\Pharmacy\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Pharmacy\Enums\PharmacyOrderChannel;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Enums\PharmacyOrderType;
use Modules\Pharmacy\Enums\PharmacyPaymentMethod;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyOrderItem;
use Modules\Pharmacy\Models\PharmacyPrescription;
use Modules\Pharmacy\Models\PharmacyProduct;
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * @group Pharmacy-Service-Checkout
 *
 * Place customer pharmacy orders from cart with payment handling. v1 supports cash
 * (COD) and wallet only — no card/UPI online gateway.
 */
class PharmacyCheckoutService
{
    public function __construct(
        private readonly PharmacyCartService $cartService,
        private readonly PharmacyPricingService $pricing,
        private readonly LocationSessionService $location,
        private readonly PharmacyPromoCodeService $promoService,
    ) {
    }

    /**
     * @param  array{payment_method: string, notes?: string|null, delivery_lat?: float|null, delivery_lng?: float|null, delivery_address?: string|null, idempotency_key?: string|null, promo_code?: string|null}  $payload
     */
    public function checkout(User $user, array $payload): PharmacyOrder
    {
        $idempotencyKey = trim((string) ($payload['idempotency_key'] ?? ''));
        if ($idempotencyKey !== '') {
            $cacheKey = 'pharmacy_checkout_idemp:'.$user->id.':'.$idempotencyKey;
            $existingId = Cache::get($cacheKey);
            if ($existingId) {
                $existing = PharmacyOrder::query()->with(['store', 'items.product', 'user'])->find($existingId);
                if ($existing && (int) $existing->user_id === (int) $user->id) {
                    return $existing;
                }
            }
        }

        $lock = Cache::lock('pharmacy_checkout_user:'.$user->id, 20);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['cart' => 'Another checkout is already in progress. Please wait a moment.']);
        }

        try {
            return $this->performCheckout($user, $payload, $idempotencyKey);
        } finally {
            optional($lock)->release();
        }
    }

    private function performCheckout(User $user, array $payload, string $idempotencyKey): PharmacyOrder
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

        $store = PharmacyStore::query()->find($store->id) ?? $store;

        if (! $store->approve || ! $store->active) {
            throw ValidationException::withMessages(['cart' => 'This store is not available for orders right now.']);
        }

        if (! app(StoreDiscoveryService::class)->isOpenNow($store)) {
            throw ValidationException::withMessages(['cart' => 'This store is currently closed.']);
        }

        $pricedLines = $this->buildPricedLinesFromCart($summary['items']);
        $totals = $this->pricing->calculateOrderTotals($store, $pricedLines, PharmacyOrderType::Delivery, $location);

        $cartLinesForPromo = array_map(static fn (array $line) => [
            'product_id' => $line['product']->id,
            'category_id' => $line['product']->pharmacy_category_id,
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

        $hasRxItem = collect($pricedLines)->contains(fn (array $line) => (bool) $line['product']->requires_prescription);
        if ($hasRxItem) {
            $hasPendingPrescription = PharmacyPrescription::query()
                ->where('pharmacy_cart_id', $cart->id)
                ->whereNull('pharmacy_order_id')
                ->exists();

            if (! $hasPendingPrescription) {
                throw ValidationException::withMessages(['prescription' => 'Please upload a prescription before placing this order — your cart has an item that requires one.']);
            }
        }

        $order = DB::transaction(function () use ($user, $paymentMethod, $location, $store, $cart, $pricedLines, $totals, $payload, $promoResult) {
            $isOnline = $paymentMethod === PharmacyPaymentMethod::Online;
            $status = $isOnline ? PharmacyOrderStatus::PendingPayment : PharmacyOrderStatus::Placed;
            $isPaid = false;

            $order = PharmacyOrder::create([
                'user_id' => $user->id,
                'pharmacy_store_id' => $store->id,
                'order_no' => PharmacyOrderService::generateOrderNo(),
                'status' => $status,
                'channel' => PharmacyOrderChannel::Online,
                'type' => PharmacyOrderType::Delivery,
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
                PharmacyOrderItem::create([
                    'pharmacy_order_id' => $order->id,
                    'pharmacy_product_id' => $line['product']->id,
                    'quantity' => $line['quantity'],
                    'base_price' => $line['unit_price'],
                    'price' => $line['line_total'],
                ]);

                // Decrement stock (best-effort; a locking strategy for concurrent orders is a
                // follow-up — see the deferred items in the architecture plan).
                $line['product']->decrement('stock_qty', $line['quantity']);
            }

            // Link any prescription(s) uploaded pre-checkout against this cart to the new
            // order, before the cart itself gets cleared below (its FK is nullOnDelete).
            PharmacyPrescription::query()
                ->where('pharmacy_cart_id', $cart->id)
                ->whereNull('pharmacy_order_id')
                ->update(['pharmacy_order_id' => $order->id]);

            if ($paymentMethod === PharmacyPaymentMethod::Wallet) {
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
            Cache::put('pharmacy_checkout_idemp:'.$user->id.':'.$idempotencyKey, $order->id, now()->addDay());
        }

        if ($order->status === PharmacyOrderStatus::Placed) {
            $order = app(PharmacyPrescriptionService::class)->holdIfPrescriptionRequired($order);
        }

        if ($order->status === PharmacyOrderStatus::Placed) {
            app(PharmacyStoreNotificationService::class)->notifyNewOrder($order);
        }

        if ($order->status === PharmacyOrderStatus::Placed && $order->store && (bool) ($order->store->auto_accept_orders ?? false)) {
            try {
                $order = app(PharmacyOrderService::class)->accept($order->store, (string) $order->id);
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

    private function resolvePaymentMethod(string $method): PharmacyPaymentMethod
    {
        return match ($method) {
            'cash' => PharmacyPaymentMethod::Cash,
            'wallet' => PharmacyPaymentMethod::Wallet,
            'online' => PharmacyPaymentMethod::Online,
            default => throw ValidationException::withMessages(['payment_method' => 'Invalid payment method selected.']),
        };
    }

    /**
     * @param  iterable<\Modules\Pharmacy\Models\PharmacyCartItem>  $items
     * @return array<int, array{product: PharmacyProduct, quantity: int, unit_price: float, line_total: float}>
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

    private function chargeWallet(User $user, PharmacyOrder $order, float $amount): void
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
            'remarks' => WalletRemarks::PHARMACY_ORDER_PAYMENT,
            'is_credit' => false,
        ]);
    }
}
