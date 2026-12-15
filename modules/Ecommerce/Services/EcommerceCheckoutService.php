<?php

namespace Modules\Ecommerce\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Enums\EcommercePaymentMethod;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus;
use Modules\Ecommerce\Exceptions\EcommerceCheckoutException;
use Modules\Ecommerce\Exceptions\InsufficientStockException;
use Modules\Ecommerce\Models\EcommerceCart;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceOrderEvent;
use Modules\Ecommerce\Models\EcommercePromoCode;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-Checkout
 *
 * Turns the cart into an order, atomically: one parent order, one sub-order per seller, stock
 * reserved, wallet charged (if chosen) and the cart emptied - all in one transaction, so a failure
 * anywhere (stock, balance, a changed price) leaves nothing behind.
 *
 * Safe to retry: `client_token` is unique per customer, so a repeated request (double tap, flaky
 * network) returns the order already placed instead of creating a second one. Concurrent checkouts
 * of one customer queue on the cart row lock.
 */
class EcommerceCheckoutService
{
    public function __construct(
        private readonly EcommerceCheckoutQuoteService $quotes,
        private readonly EcommerceInventoryService $inventory,
    ) {
    }

    /**
     * @param  array{client_token: string, payment_method: string, quote_token: string, contact_name?: ?string, contact_phone?: ?string, address: string, lat: float, lng: float}  $input
     * @return array{order: EcommerceOrder, replayed: bool}
     *
     * @throws EcommerceCheckoutException
     * @throws ValidationException
     */
    public function place(User $user, array $input, ?string $zoneId): array
    {
        if ($existing = $this->findByToken($user, $input['client_token'])) {
            return ['order' => $existing, 'replayed' => true];
        }

        $method = EcommercePaymentMethod::from($input['payment_method']);

        try {
            $order = DB::transaction(function () use ($user, $input, $zoneId, $method) {
                $cart = EcommerceCart::query()->where('user_id', $user->id)->lockForUpdate()->first();

                // A concurrent request with the same token may have finished while we waited for the lock.
                if ($existing = $this->findByToken($user, $input['client_token'])) {
                    return $existing->setAttribute('replayed_flag', true);
                }
                if (! $cart) {
                    throw new EcommerceCheckoutException('cart_empty', 'Your cart is empty.');
                }

                $quote = $this->quotes->build($user, ['lat' => $input['lat'], 'lng' => $input['lng']], $zoneId, $input['promo_code'] ?? null);
                if (filled($input['promo_code'] ?? null) && ! ($quote['promo']['applied'] ?? false)) {
                    throw new EcommerceCheckoutException('promo_invalid', (string) ($quote['promo']['error'] ?? 'This code cannot be used.'), [], $this->quotes->present($quote), 422);
                }

                if (! $quote['placeable']) {
                    $issues = [];
                    foreach ($quote['groups'] as $g) {
                        foreach (array_filter([$g['shipping_error'], $g['minimum_order_error']]) as $error) {
                            $issues[] = ['code' => $error['code'], 'message' => $error['message'], 'seller_id' => $g['seller']['id']];
                        }
                    }
                    $belowMinimum = collect($quote['groups'])->contains(fn ($g) => $g['minimum_order_error'] !== null);
                    throw $belowMinimum && collect($quote['groups'])->every(fn ($g) => $g['shipping_error'] === null)
                        ? new EcommerceCheckoutException('minimum_order', 'Some sellers need a bigger order.', $issues, $this->quotes->present($quote), 422)
                        : new EcommerceCheckoutException('shipping_unavailable', 'Delivery is not available for some sellers.', $issues, $this->quotes->present($quote), 422);
                }
                if ($method === EcommercePaymentMethod::Cod && ! $quote['cod']['available']) {
                    throw new EcommerceCheckoutException('cod_not_available', (string) $quote['cod']['reason'], [], $this->quotes->present($quote), 422);
                }
                if (! hash_equals($quote['quote_token'], $input['quote_token'])) {
                    throw new EcommerceCheckoutException('quote_changed', 'Prices or availability changed. Please review your order.', [], $this->quotes->present($quote), 409);
                }

                try {
                    $this->inventory->reserve($this->quantities($quote));
                } catch (InsufficientStockException $e) {
                    throw new EcommerceCheckoutException('insufficient_stock', 'An item just went out of stock.', [], null, 409);
                }

                $order = $this->createOrder($user, $input, $zoneId, $method, $quote);

                if ($method === EcommercePaymentMethod::Wallet) {
                    $this->chargeWallet($user, $order);
                }

                $cart->items()->delete();
                $cart->update(['promo_code' => null]);

                return $order;
            });
        } catch (QueryException $e) {
            // Lost an idempotency race the lock did not cover (e.g. the customer's first-ever cart row).
            if ($existing = $this->findByToken($user, $input['client_token'])) {
                return ['order' => $existing, 'replayed' => true];
            }
            throw $e;
        }

        $replayed = (bool) $order->getAttribute('replayed_flag');
        if (! $replayed) {
            $order->loadMissing('subOrders');
            if ($order->payment_method === EcommercePaymentMethod::Online->value) {
                // Sellers hear about it only once the gateway settles; the customer's feed shows it at once.
                app(EcommerceOrderNotifier::class)->handleOrder($order, EcommerceOrderNotifier::PAYMENT_PENDING);
            } else {
                foreach ($order->subOrders as $sub) {
                    app(EcommerceOrderNotifier::class)->handle($sub, EcommerceOrderNotifier::NEW_ORDER);
                }
            }
        }
        $order->offsetUnset('replayed_flag');

        return ['order' => $order->load(['subOrders.items', 'subOrders.store', 'subOrders.refundRequests']), 'replayed' => $replayed];
    }

    /** Minutes an unpaid online order is held (setting `ecommerce_order_auto_cancel_mins`, default 15). */
    public static function paymentWindowMinutes(): int
    {
        return max((int) (get_settings('ecommerce_order_auto_cancel_mins') ?: 15), 1);
    }

    private function findByToken(User $user, string $token): ?EcommerceOrder
    {
        return EcommerceOrder::query()
            ->where('user_id', $user->id)
            ->where('client_token', $token)
            ->with(['subOrders.items', 'subOrders.store', 'subOrders.refundRequests'])
            ->first();
    }

    /** @return array<int, int> variantId => qty */
    private function quantities(array $quote): array
    {
        $out = [];
        foreach ($quote['groups'] as $group) {
            foreach ($group['_lines'] as $line) {
                $out[$line['variant']->id] = ($out[$line['variant']->id] ?? 0) + $line['quantity'];
            }
        }

        return $out;
    }

    private function createOrder(User $user, array $input, ?string $zoneId, EcommercePaymentMethod $method, array $quote): EcommerceOrder
    {
        $now = now();
        $totals = $quote['totals'];
        $online = $method === EcommercePaymentMethod::Online;

        $order = EcommerceOrder::query()->create([
            'order_no' => $this->orderNo(),
            'user_id' => $user->id,
            'client_token' => $input['client_token'],
            'contact_name' => $input['contact_name'] ?? $user->name,
            'contact_phone' => $input['contact_phone'] ?? $user->mobile ?? null,
            'delivery_address' => $input['address'],
            'delivery_latitude' => $input['lat'],
            'delivery_longitude' => $input['lng'],
            'zone_id' => $zoneId,
            'payment_method' => $method->value,
            'is_paid' => $method === EcommercePaymentMethod::Wallet,
            // An online order is held for a short window; after it the sweep releases the stock.
            'payment_expires_at' => $online ? $now->copy()->addMinutes(self::paymentWindowMinutes()) : null,
            'paid_at' => $method === EcommercePaymentMethod::Wallet ? $now : null,
            'currency_code' => get_settings('currency_code') ?: null,
            'items_total' => $totals['items_total'],
            'shipping_total' => $totals['shipping_total'],
            'handling_total' => $totals['handling_total'],
            'platform_fee_total' => $totals['platform_fee_total'],
            'promo_code_id' => $quote['promo']['_promo'] ?? null,
            'promo_code' => $quote['promo']['code'] ?? null,
            'discount_total' => $totals['discount_total'],
            'tax_total' => $totals['tax_total'],
            'grand_total' => $totals['grand_total'],
            'placed_at' => $now,
        ]);

        $confirmHours = max((int) (get_settings('ecommerce_seller_confirm_hours') ?: 12), 1);

        foreach ($quote['groups'] as $i => $group) {
            $store = $group['_lines'][0]['variant']->product->store;
            // Auto-accept (and the confirm clock) only start once an online order is actually paid.
            $auto = (bool) $store->auto_accept_orders && ! $online;

            $sub = EcommerceSubOrder::query()->create([
                'ecommerce_order_id' => $order->id,
                'ecommerce_store_id' => $group['seller']['id'],
                'sub_order_no' => $order->order_no.'-'.($i + 1),
                'status' => $online
                    ? EcommerceSubOrderStatus::PendingPayment
                    : ($auto ? EcommerceSubOrderStatus::SellerConfirmed : EcommerceSubOrderStatus::Placed),
                'items_total' => $group['items_total'],
                'shipping_fee' => $group['shipping_fee'],
                'free_shipping_applied' => $group['free_shipping_applied'],
                'shipping_cost' => $group['shipping_cost'],
                'handling_fee' => $group['handling_fee'],
                'platform_fee' => $group['platform_fee'],
                'discount_total' => $group['discount_total'],
                'tax_total' => $group['tax_total'],
                'total' => $group['total'],
                'commission_amount' => $group['commission_amount'],
                'seller_net' => $group['seller_net'],
                'courier_size_tier_id' => $group['courier_size_tier_id'],
                'courier_total_price' => $group['courier_total_price'],
                'courier_driver_amount' => $group['courier_driver_amount'],
                'parcel_weight_grams' => $group['parcel_weight_grams'],
                'delivery_code' => EcommerceCourierService::deliveryCodeEnabled() ? str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT) : null,
                'seller_confirm_by' => ($auto || $online) ? null : $now->copy()->addHours($confirmHours),
                'confirmed_at' => $auto ? $now : null,
            ]);

            foreach ($group['_lines'] as $line) {
                $sub->items()->create([
                    'ecommerce_product_variant_id' => $line['variant']->id,
                    'ecommerce_product_id' => $line['product']->id,
                    'ecommerce_category_id' => $line['product']->ecommerce_category_id,
                    'product_name' => $line['name'],
                    'variant_label' => $line['label'] ?: null,
                    'sku' => $line['sku'],
                    'image' => $line['image'],
                    'unit_price' => $line['unit_price'],
                    'quantity' => $line['quantity'],
                    'tax_amount' => $line['tax_amount'],
                    'line_total' => $line['line_total'],
                    'commission_percent' => $line['commission_percent'],
                    'discount_amount' => $line['discount_amount'] ?? 0,
                    'is_returnable' => $line['is_returnable'],
                    'return_window_days' => $line['return_window_days'],
                    'weight_grams' => $line['weight_grams'],
                ]);
            }

            EcommerceOrderEvent::query()->create([
                'ecommerce_order_id' => $order->id,
                'ecommerce_sub_order_id' => $sub->id,
                'type' => $online ? 'awaiting_payment' : 'placed',
                'actor' => 'customer',
                'meta' => ['auto_accepted' => $auto],
            ]);
        }

        if (($quote['promo']['applied'] ?? false) && ! empty($quote['promo']['_promo'])) {
            // Inside the placement transaction: a refused (used up) code rolls the whole order back.
            app(EcommercePromoService::class)->redeem(EcommercePromoCode::query()->findOrFail($quote['promo']['_promo']), $order, (float) $quote['promo']['discount']);
        }

        return $order;
    }

    private function chargeWallet(User $user, EcommerceOrder $order): void
    {
        $amount = (float) $order->grand_total;
        $wallet = UserWallet::query()->firstOrCreate(['user_id' => $user->id]);
        $wallet = UserWallet::query()->whereKey($wallet->getKey())->lockForUpdate()->first();

        if ($amount > (float) $wallet->amount_balance) {
            throw ValidationException::withMessages(['payment_method' => 'Insufficient wallet balance.']);
        }

        $wallet->amount_balance = round((float) $wallet->amount_balance - $amount, 2);
        $wallet->amount_spent = round((float) $wallet->amount_spent + $amount, 2);
        $wallet->save();

        UserWalletHistory::query()->create([
            'user_id' => $user->id,
            'amount' => $amount,
            'transaction_id' => $order->id,
            'remarks' => WalletRemarks::ECOMMERCE_ORDER_PAYMENT,
            'is_credit' => false,
        ]);
    }

    private function orderNo(): string
    {
        do {
            $no = 'EC'.now()->format('ymd').strtoupper(Str::random(6));
        } while (EcommerceOrder::query()->where('order_no', $no)->exists());

        return $no;
    }
}
