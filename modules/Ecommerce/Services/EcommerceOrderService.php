<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Modules\Ecommerce\Models\EcommerceOrder;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceOrderEvent;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-Order
 *
 * The sub-order state machine for this phase:
 *
 *   placed -> seller_confirmed -> packed
 *   placed | seller_confirmed -> seller_rejected | cancelled (customer)
 *   placed (past its deadline)  -> expired
 *
 * Every transition locks the sub-order row and re-checks its status inside the lock, so two taps, two
 * devices or the expiry sweep racing a seller can never apply twice. A failed sub-order releases its
 * reserved stock and refunds its own share (wallet orders); other sellers' sub-orders are untouched.
 * Packing consumes the reservation: the goods have left the shelf.
 */
class EcommerceOrderService
{
    /** Statuses shown under the seller's "With courier" tab. */
    public const WITH_COURIER = ['packed', 'awaiting_courier', 'courier_assigned', 'out_for_delivery', 'courier_unavailable', 'delivery_failed', 'returning_to_seller'];

    /** Statuses shown under the seller's History tab. */
    public const SELLER_HISTORY = ['seller_rejected', 'cancelled', 'expired', 'delivered', 'returned_to_seller'];

    public function __construct(
        private readonly EcommerceInventoryService $inventory,
        private readonly EcommerceRefundService $refunds,
    ) {
    }

    /**
     * Seller tab counts: new (awaiting confirm), to_pack, packed (= packed and with the courier, not yet delivered),
     * history (rejected / cancelled / expired / delivered / returned).
     *
     * @return array{new: int, to_pack: int, packed: int, history: int}
     */
    public function counts(int $storeId): array
    {
        $by = EcommerceSubOrder::query()->where('ecommerce_store_id', $storeId)
            ->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status');

        return [
            'new' => (int) ($by['placed'] ?? 0),
            'to_pack' => (int) ($by['seller_confirmed'] ?? 0),
            'packed' => (int) collect(self::WITH_COURIER)->sum(fn ($s) => $by[$s] ?? 0),
            'history' => (int) collect(self::SELLER_HISTORY)->sum(fn ($s) => $by[$s] ?? 0),
        ];
    }

    public function confirm(int $subOrderId, int $storeId): EcommerceSubOrder
    {
        return $this->transition($subOrderId, $storeId, function (EcommerceSubOrder $sub) {
            $this->require($sub, [Status::Placed], 'Only a new order can be confirmed.');
            if ($sub->seller_confirm_by && $sub->seller_confirm_by->isPast()) {
                throw new EcommerceOrderException('confirm_window_passed', 'The time to confirm this order has passed.');
            }
            $sub->update(['status' => Status::SellerConfirmed, 'confirmed_at' => now(), 'seller_confirm_by' => null]);
            $this->event($sub, 'confirmed', 'seller');

            return EcommerceOrderNotifier::CONFIRMED;
        });
    }

    public function reject(int $subOrderId, int $storeId, string $reason): EcommerceSubOrder
    {
        return $this->transition($subOrderId, $storeId, function (EcommerceSubOrder $sub) use ($reason) {
            $this->require($sub, [Status::Placed, Status::SellerConfirmed], 'This order can no longer be rejected.');
            $this->fail($sub, Status::SellerRejected, 'seller', $reason);

            return EcommerceOrderNotifier::REJECTED;
        });
    }

    public function pack(int $subOrderId, int $storeId): EcommerceSubOrder
    {
        return $this->transition($subOrderId, $storeId, function (EcommerceSubOrder $sub) {
            $this->require($sub, [Status::SellerConfirmed], 'Confirm the order before packing it.');
            $this->inventory->commit($this->quantities($sub));
            $sub->update(['status' => Status::Packed, 'packed_at' => now()]);
            $this->event($sub, 'packed', 'seller');

            // Packing is the "ready for pickup" tap: hand the parcel to a courier once this has committed. A
            // failure there never undoes the pack; the repair sweep retries.
            $subId = $sub->id;
            DB::afterCommit(fn () => app(EcommerceCourierService::class)->handoff($subId));

            return EcommerceOrderNotifier::PACKED;
        });
    }

    public function cancelByCustomer(int $subOrderId, User $user, ?string $reason = null): EcommerceSubOrder
    {
        $sub = EcommerceSubOrder::query()->with('order')->find($subOrderId);
        if (! $sub || $sub->order->user_id !== $user->id) {
            throw new EcommerceOrderException('not_found', 'Order not found.', 404);
        }

        return $this->transition($subOrderId, null, function (EcommerceSubOrder $sub) use ($reason) {
            $policy = app(EcommerceCancellationService::class);
            $quote = $policy->quote($sub);
            if (! $quote['can_cancel']) {
                throw new EcommerceOrderException('cannot_cancel', $quote['warning_message'] ?? 'This order can no longer be cancelled.');
            }
            // Cancelling before paying never reached the seller, so the seller is not told.
            $wasUnpaid = $sub->status === Status::PendingPayment;
            $driverId = $policy->claimedDriverId($sub);
            $this->fail($sub, Status::Cancelled, 'customer', $reason ?: 'Cancelled by customer', $quote['is_paid'] ? $quote['refund_amount'] : null);
            if ($quote['stage'] !== 'pending_payment') {
                $policy->record($sub, $quote, $reason ?: 'Cancelled by customer', $driverId);
            }

            return $wasUnpaid ? EcommerceOrderNotifier::PAYMENT_CANCELLED : EcommerceOrderNotifier::CANCELLED;
        });
    }

    /**
     * An admin cancels a share that is packed (or waiting for / with a courier that has not picked it up): the courier
     * job is withdrawn, the goods go back on the shelf and the customer is refunded everything.
     */
    public function adminCancel(int $subOrderId, string $reason): EcommerceSubOrder
    {
        return $this->transition($subOrderId, null, function (EcommerceSubOrder $sub) use ($reason) {
            $this->require($sub, [Status::Placed, Status::SellerConfirmed, Status::Packed, Status::AwaitingCourier, Status::CourierAssigned, Status::CourierUnavailable], 'This order can no longer be cancelled by an admin.');
            $this->fail($sub, Status::Cancelled, 'admin', $reason);

            return EcommerceOrderNotifier::ADMIN_CANCELLED;
        });
    }

    /**
     * The customer abandons an online order they have not paid for: every still-unpaid seller share is
     * released at once (stock back on the shelf). Shares that already moved on are left alone.
     *
     * @return int how many sub-orders were cancelled
     */
    public function cancelUnpaidOrder(string $orderId, User $user): int
    {
        $order = EcommerceOrder::query()->where('user_id', $user->id)->find($orderId);
        if (! $order) {
            throw new EcommerceOrderException('not_found', 'Order not found.', 404);
        }

        $cancelled = 0;
        foreach ($order->subOrders()->where('status', Status::PendingPayment->value)->pluck('id') as $id) {
            try {
                $this->cancelByCustomer((int) $id, $user, 'Payment cancelled');
                $cancelled++;
            } catch (EcommerceOrderException $e) {
                // Paid or released a moment ago: nothing left to cancel for this share.
            }
        }

        if ($cancelled === 0) {
            throw new EcommerceOrderException('cannot_cancel', 'This order has nothing left to cancel.');
        }

        return $cancelled;
    }

    /**
     * Sweep: release online orders whose payment window ran out. Their stock goes back on sale; nothing was
     * paid so nothing is refunded. A payment that arrives later is caught by the settlement service.
     *
     * @return int how many sub-orders were released
     */
    public function expireUnpaid(): int
    {
        $ids = EcommerceSubOrder::query()
            ->where('status', Status::PendingPayment->value)
            ->whereHas('order', fn ($q) => $q
                ->where('is_paid', false)
                ->whereNotNull('payment_expires_at')
                ->where('payment_expires_at', '<=', now()))
            ->orderBy('id')
            ->pluck('id');

        $released = 0;
        foreach ($ids as $id) {
            try {
                $this->transition($id, null, function (EcommerceSubOrder $sub) use (&$released) {
                    // Re-check under the lock: the gateway may have settled it a moment ago.
                    if ($sub->status !== Status::PendingPayment) {
                        return null;
                    }
                    $this->fail($sub, Status::Expired, 'system', 'Payment not completed in time');
                    $released++;

                    return EcommerceOrderNotifier::PAYMENT_EXPIRED;
                });
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $released;
    }

    /** Sweep: expire every unconfirmed sub-order past its deadline. @return int how many expired */
    public function expireOverdue(): int
    {
        $ids = EcommerceSubOrder::query()
            ->where('status', Status::Placed->value)
            ->whereNotNull('seller_confirm_by')
            ->where('seller_confirm_by', '<=', now())
            ->orderBy('id')
            ->pluck('id');

        $expired = 0;
        foreach ($ids as $id) {
            try {
                $this->transition($id, null, function (EcommerceSubOrder $sub) use (&$expired) {
                    // Re-check inside the lock: the seller may have confirmed a moment ago.
                    if ($sub->status !== Status::Placed || ! $sub->seller_confirm_by || $sub->seller_confirm_by->isFuture()) {
                        return null;
                    }
                    $this->fail($sub, Status::Expired, 'system', 'Seller did not confirm in time');
                    $expired++;

                    return EcommerceOrderNotifier::EXPIRED;
                });
            } catch (\Throwable $e) {
                report($e);   // one bad row must not stop the sweep
            }
        }

        return $expired;
    }

    // ------------------------------------------------------------ internals

    /**
     * Lock the row, run the change, return the fresh sub-order. `$storeId` null = no seller scoping.
     * `$apply` returns the event type to announce after commit (null = nothing happened).
     */
    private function transition(int $subOrderId, ?int $storeId, callable $apply): EcommerceSubOrder
    {
        return DB::transaction(function () use ($subOrderId, $storeId, $apply) {
            $sub = EcommerceSubOrder::query()->whereKey($subOrderId)
                // A seller never sees (or can act on) an order that has not been paid for yet.
                ->when($storeId !== null, fn ($q) => $q->where('ecommerce_store_id', $storeId)->where('status', '!=', Status::PendingPayment->value))
                ->lockForUpdate()->first();

            if (! $sub) {
                throw new EcommerceOrderException('not_found', 'Order not found.', 404);
            }

            $type = $apply($sub);
            $fresh = $sub->fresh(['order', 'items', 'store']);

            if (is_string($type)) {
                DB::afterCommit(fn () => app(EcommerceOrderNotifier::class)->handle($fresh, $type));
            }

            return $fresh;
        });
    }

    /** @param list<Status> $allowed */
    private function require(EcommerceSubOrder $sub, array $allowed, string $message): void
    {
        if (! in_array($sub->status, $allowed, true)) {
            throw new EcommerceOrderException('invalid_state', $message);
        }
    }

    private function fail(EcommerceSubOrder $sub, Status $status, string $actor, string $reason, ?float $refund = null): void
    {
        // Goods already packed had their stock consumed, so they go back on the shelf; earlier shares only held it.
        if ($sub->status->stockConsumed()) {
            $this->inventory->restock($this->quantities($sub));
        } else {
            $this->inventory->release($this->quantities($sub));
        }
        // A courier job nobody has collected yet is withdrawn with the share.
        app(EcommerceCourierService::class)->cancelOpenJob($sub, $actor === 'admin' ? 'admin' : 'system');
        $sub->update([
            'status' => $status,
            'cancelled_at' => now(),
            'cancelled_by' => $actor,
            'cancel_reason' => mb_substr($reason, 0, 255),
            'seller_confirm_by' => null,
        ]);
        // A customer's cancellation after the free window gets back less than the whole share (fee, delivery charge kept).
        $refunded = $refund !== null && $refund <= 0
            ? 0.0
            : $this->refunds->refundSubOrder($sub, $sub->order()->first(), $actor, $reason, $refund);
        $this->event($sub, $status->value, $actor, $reason, ['refunded' => $refunded]);
        // Nothing of the order will be delivered: a one-per-customer code is not used up.
        app(EcommercePromoService::class)->releaseIfDead((string) $sub->ecommerce_order_id);
    }

    /** @return array<int, int> variantId => qty (lines whose variant was hard-deleted have nothing to move) */
    private function quantities(EcommerceSubOrder $sub): array
    {
        $out = [];
        foreach ($sub->items()->get() as $item) {
            if ($item->ecommerce_product_variant_id) {
                $out[$item->ecommerce_product_variant_id] = ($out[$item->ecommerce_product_variant_id] ?? 0) + $item->quantity;
            }
        }

        return $out;
    }

    private function event(EcommerceSubOrder $sub, string $type, string $actor, ?string $note = null, array $meta = []): void
    {
        EcommerceOrderEvent::query()->create([
            'ecommerce_order_id' => $sub->ecommerce_order_id,
            'ecommerce_sub_order_id' => $sub->id,
            'type' => $type,
            'actor' => $actor,
            'note' => $note ? mb_substr($note, 0, 255) : null,
            'meta' => $meta ?: null,
        ]);
    }
}
