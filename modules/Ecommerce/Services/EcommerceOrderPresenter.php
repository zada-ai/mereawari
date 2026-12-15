<?php

namespace Modules\Ecommerce\Services;

use Modules\Ecommerce\Enums\EcommerceSubOrderStatus;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-OrderPresenter
 *
 * Customer-facing JSON for an order and its per-seller sub-orders.
 */
class EcommerceOrderPresenter
{
    /**
     * One status for the whole order, derived from its seller shares (the parent has no status of its own):
     * awaiting_payment | processing | packed | out_for_delivery | partially_delivered | delivered | cancelled.
     *
     * @return array{status: string, label: string}
     */
    public static function summary(EcommerceOrder $order): array
    {
        $subs = $order->relationLoaded('subOrders') ? $order->subOrders : $order->subOrders()->get();
        $live = $subs->reject(fn (EcommerceSubOrder $s) => $s->status->isDead());

        return match (true) {
            $subs->isEmpty() || $live->isEmpty() => ['status' => 'cancelled', 'label' => 'Cancelled'],
            $live->contains(fn (EcommerceSubOrder $s) => $s->status === EcommerceSubOrderStatus::PendingPayment) => ['status' => 'awaiting_payment', 'label' => 'Awaiting payment'],
            $live->every(fn (EcommerceSubOrder $s) => $s->status === EcommerceSubOrderStatus::Delivered) => ['status' => 'delivered', 'label' => 'Delivered'],
            // Some packages have arrived and others have not: the order is neither "delivered" nor "processing".
            $live->contains(fn (EcommerceSubOrder $s) => $s->status === EcommerceSubOrderStatus::Delivered) => ['status' => 'partially_delivered', 'label' => 'Partly delivered'],
            $live->contains(fn (EcommerceSubOrder $s) => $s->status === EcommerceSubOrderStatus::OutForDelivery) => ['status' => 'out_for_delivery', 'label' => 'Out for delivery'],
            $live->every(fn (EcommerceSubOrder $s) => $s->status->isWithCourier() || $s->status === EcommerceSubOrderStatus::Delivered) => ['status' => 'packed', 'label' => 'Packed'],
            default => ['status' => 'processing', 'label' => 'Processing'],
        };
    }

    /** Money still to be paid through the gateway: the unpaid seller shares of an online order. */
    public static function amountDue(EcommerceOrder $order): float
    {
        if ($order->payment_method !== 'online' || $order->is_paid) {
            return 0.0;
        }
        $subs = $order->relationLoaded('subOrders') ? $order->subOrders : $order->subOrders()->get();

        return round((float) $subs->filter(fn (EcommerceSubOrder $s) => $s->status === EcommerceSubOrderStatus::PendingPayment)->sum('total'), 2);
    }

    public static function paymentDue(EcommerceOrder $order): bool
    {
        return self::amountDue($order) > 0;
    }

    /** @return array<string, mixed> */
    private ?EcommerceCancellationService $cancellation = null;

    /**
     * How the order was paid, for the receipt: the method, whether it is settled, and for an online payment the
     * gateway and its reference (what the customer quotes to their bank).
     *
     * @return array{method: string, is_paid: bool, paid_at: ?string, gateway: ?string, reference: ?string}
     */
    public function paymentOf(EcommerceOrder $order): array
    {
        $payment = $order->payment_method === 'online' && $order->is_paid
            ? \Illuminate\Support\Facades\DB::table('payments')->where('ecommerce_order_id', $order->id)->where('is_paid', true)->orderByDesc('created_at')->first()
            : null;

        return [
            'method' => (string) $order->payment_method,
            'is_paid' => (bool) $order->is_paid,
            'paid_at' => $order->paid_at?->toIso8601String(),
            'gateway' => $payment->gateway ?? null,
            'reference' => $payment->gateway_reference ?? ($payment->gateway_order_id ?? null),
        ];
    }

    /** @return array{rating: int, comment: ?string, tags: list<string>}|null */
    private function deliveryRatingOf(EcommerceSubOrder $sub): ?array
    {
        $row = $sub->relationLoaded('deliveryRating') ? $sub->deliveryRating : $sub->deliveryRating()->first();

        return $row ? ['rating' => (int) $row->rating, 'comment' => $row->comment, 'tags' => $row->tags ?? []] : null;
    }

    private ?EcommerceShipmentEstimator $estimator = null;

    private function estimator(): EcommerceShipmentEstimator
    {
        return $this->estimator ??= app(EcommerceShipmentEstimator::class);
    }

    /** The latest estimate among the packages still on their way: when the whole order should be complete. */
    private function orderEstimate(EcommerceOrder $order): ?\Carbon\CarbonImmutable
    {
        $latest = null;
        foreach ($order->subOrders as $s) {
            $at = $this->estimator()->shown($s);
            if ($at !== null && ($latest === null || $at->greaterThan($latest))) {
                $latest = $at;
            }
        }

        return $latest;
    }

    /**
     * How many packages the order is in and where they are: `total` counts the ones still going to arrive or arrived.
     *
     * @return array{total: int, delivered: int, in_progress: int, cancelled: int}
     */
    private function shipmentCounts(EcommerceOrder $order): array
    {
        $dead = $order->subOrders->filter(fn (EcommerceSubOrder $s) => $s->status->isDead())->count();
        $delivered = $order->subOrders->filter(fn (EcommerceSubOrder $s) => $s->status === EcommerceSubOrderStatus::Delivered)->count();
        $total = $order->subOrders->count() - $dead;

        return ['total' => $total, 'delivered' => $delivered, 'in_progress' => $total - $delivered, 'cancelled' => $dead];
    }

    private ?object $memoFor = null;

    /** Settings and the policy are read once per request (a list of orders reads them once), never carried to the next one. */
    private function fresh(): void
    {
        if ($this->memoFor !== request()) {
            $this->memoFor = request();
            $this->cancellation = null;
            $this->codeOn = null;
        }
    }

    private function cancellation(): EcommerceCancellationService
    {
        $this->fresh();

        return $this->cancellation ??= app(EcommerceCancellationService::class);
    }

    private ?bool $codeOn = null;

    /** Read once per presenter, not once per share. */
    private function codeOn(): bool
    {
        $this->fresh();

        return $this->codeOn ??= EcommerceCourierService::deliveryCodeEnabled();
    }

    public function order(EcommerceOrder $order): array
    {
        $order->loadMissing(['subOrders.items', 'subOrders.store', 'subOrders.refundRequests']);
        $summary = self::summary($order);

        return [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'payment_method' => $order->payment_method,
            'is_paid' => $order->is_paid,
            'payment_due' => self::paymentDue($order),
            'amount_due' => self::amountDue($order),
            'payment_expires_at' => self::paymentDue($order) ? $order->payment_expires_at?->toIso8601String() : null,
            'status' => $summary['status'],
            'status_label' => $summary['label'],
            'currency_code' => $order->currency_code,
            'delivery_address' => $order->delivery_address,
            'contact_name' => $order->contact_name,
            'contact_phone' => $order->contact_phone,
            'items_total' => $order->items_total,
            'shipping_total' => $order->shipping_total,
            'handling_total' => $order->handling_total,
            'platform_fee_total' => $order->platform_fee_total,
            'discount_total' => $order->discount_total,
            'promo_code' => $order->promo_code,
            'tax_total' => $order->tax_total,
            'grand_total' => $order->grand_total,
            'refunded_total' => $order->refunded_total,
            'placed_at' => $order->placed_at?->toIso8601String(),
            'estimated_delivery_at' => $this->orderEstimate($order)?->toIso8601String(),
            'shipments' => $this->shipmentCounts($order),
            'sub_orders' => $order->subOrders->map(fn (EcommerceSubOrder $s) => $this->subOrder($s))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public function subOrder(EcommerceSubOrder $sub): array
    {
        return [
            'id' => $sub->id,
            'sub_order_no' => $sub->sub_order_no,
            'status' => $sub->status->value,
            'status_label' => $sub->status->label(),
            'seller' => ['id' => $sub->ecommerce_store_id, 'name' => $sub->store?->name],
            'items_total' => $sub->items_total,
            'shipping_fee' => $sub->shipping_fee,
            'free_shipping_applied' => $sub->free_shipping_applied,
            'handling_fee' => $sub->handling_fee,
            'platform_fee' => $sub->platform_fee,
            'discount_total' => $sub->discount_total,
            'tax_total' => $sub->tax_total,
            'total' => $sub->total,
            'refunded_amount' => $sub->refunded_amount,
            'refund' => $this->refundOf($sub),
            'delivery_code' => $sub->status === EcommerceSubOrderStatus::PendingPayment || ! $this->codeOn() ? null : $sub->delivery_code,
            'courier' => $this->courierOf($sub),
            'can_cancel' => $this->cancellation()->canCustomerCancel($sub),
            'cancellation_fee' => $sub->cancellation_fee,
            'estimated_delivery_at' => $this->estimator()->shown($sub)?->toIso8601String(),
            'original_estimate_at' => $sub->original_estimate_at && $this->estimator()->shown($sub) ? $sub->original_estimate_at->toIso8601String() : null,
            'running_late' => $this->estimator()->runningLate($sub),
            'delivery_rating' => $this->deliveryRatingOf($sub),
            'can_rate_delivery' => $sub->status === EcommerceSubOrderStatus::Delivered && $sub->delivered_at !== null
                && now()->lessThanOrEqualTo($sub->delivered_at->copy()->addDays(EcommerceDeliveryRatingService::WINDOW_DAYS)) && $this->deliveryRatingOf($sub) === null,
            // Handed over against the customer's code (the delivery code is on, and a code was issued).
            'otp_verified' => $sub->status === EcommerceSubOrderStatus::Delivered && $sub->delivery_code !== null,
            'return' => $this->returnOf($sub),
            'items' => $sub->items->map(fn ($i) => [
                'id' => $i->id,
                'status' => $sub->status->value,
                'status_label' => $sub->status->label(),
                'name' => $i->product_name,
                'label' => $i->variant_label,
                'image_url' => $i->image,
                'unit_price' => $i->unit_price,
                'quantity' => $i->quantity,
                'line_total' => $i->line_total,
                'is_returnable' => $i->is_returnable,
                'return_window_days' => $i->return_window_days,
            ])->all(),
        ];
    }

    /**
     * Whether (and until when) the customer can return something from this share, plus its latest return.
     *
     * @return array<string, mixed>|null
     */
    private function returnOf(EcommerceSubOrder $sub): ?array
    {
        if ($sub->status !== EcommerceSubOrderStatus::Delivered) {
            return null;
        }
        $latest = $sub->relationLoaded('returns') ? $sub->returns->sortByDesc('id')->first() : null;
        $open = $sub->relationLoaded('returns') && $sub->returns->contains(fn ($r) => $r->status->isOpen());

        return [
            'can_return' => ! $open && $sub->return_deadline_at !== null && now()->lessThanOrEqualTo($sub->return_deadline_at) && $sub->items->contains(fn ($i) => $i->is_returnable && $i->return_window_days > 0),
            'deadline' => $sub->return_deadline_at?->toIso8601String(),
            'latest' => $latest ? ['id' => $latest->id, 'return_no' => $latest->return_no, 'status' => $latest->status->value, 'status_label' => $latest->status->label()] : null,
        ];
    }

    /**
     * Delivery progress of a share that has left the seller: the stage the customer sees, who is bringing it, and when it
     * was picked up / delivered. Null before packing.
     *
     * @return array<string, mixed>|null
     */
    private function courierOf(EcommerceSubOrder $sub): ?array
    {
        if (! $sub->status->stockConsumed()) {
            return null;
        }

        return [
            'driver_name' => $sub->driver_name,
            'handed_off_at' => $sub->handed_off_at?->toIso8601String(),
            'picked_up_at' => $sub->picked_up_at?->toIso8601String(),
            'delivered_at' => $sub->delivered_at?->toIso8601String(),
            'delivery_failed' => $sub->status->isDeliveryFailure(),
            'delivery_fault' => $sub->delivery_fault,
            'waiting_since' => $sub->courier_unavailable_at?->toIso8601String(),
        ];
    }

    /**
     * Where this share's money stands: null when nothing was refunded or queued; otherwise `completed`
     * (credited to the wallet, or paid out through the gateway), `requested` (gateway refund queued, an admin
     * pays it out) or `declined`.
     *
     * @return array{status: string, amount: float}|null
     */
    private function refundOf(EcommerceSubOrder $sub): ?array
    {
        $request = $sub->refundRequests->sortByDesc('id')->first();
        if ($request) {
            return ['status' => $request->status, 'amount' => (float) $request->refund_amount];
        }
        if ($sub->refunded_amount > 0) {
            return ['status' => 'completed', 'amount' => (float) $sub->refunded_amount];
        }

        return null;
    }

    /**
     * The seller's view of their share. The customer's name is always shown; the delivery address only
     * once the seller has accepted the order, and the phone never (the courier handles contact).
     *
     * @return array<string, mixed>
     */
    public function sellerSubOrder(EcommerceSubOrder $sub): array
    {
        $sub->loadMissing(['order', 'items']);
        $order = $sub->order;
        $accepted = $sub->status->value !== 'placed';

        return [
            'id' => $sub->id,
            'sub_order_no' => $sub->sub_order_no,
            'order_no' => $order->order_no,
            'status' => $sub->status->value,
            'status_label' => $sub->status->label(),
            'placed_at' => $order->placed_at?->toIso8601String(),
            'seller_confirm_by' => $sub->seller_confirm_by?->toIso8601String(),
            'payment_method' => $order->payment_method,
            'is_paid' => $order->is_paid,
            'customer_name' => $order->contact_name,
            'delivery_address' => $accepted ? $order->delivery_address : null,
            'items_total' => $sub->items_total,
            'shipping_fee' => $sub->shipping_fee,
            'free_shipping_applied' => $sub->free_shipping_applied,
            'handling_fee' => $sub->handling_fee,
            'platform_fee' => $sub->platform_fee,
            'discount_total' => $sub->discount_total,
            'tax_total' => $sub->tax_total,
            'total' => $sub->total,
            'commission_amount' => $sub->commission_amount,
            'seller_net' => $sub->seller_net,
            'cancel_reason' => $sub->cancel_reason,
            'cancelled_by' => $sub->cancelled_by,
            'courier' => $sub->status->stockConsumed() ? [
                'driver_name' => $sub->driver_name,
                // The handover code the seller gives the driver; no longer needed once the parcel has left.
                'pickup_code' => in_array($sub->status->value, ['packed', 'awaiting_courier', 'courier_assigned', 'courier_unavailable'], true) ? $sub->pickup_code : null,
                'handed_off_at' => $sub->handed_off_at?->toIso8601String(),
                'picked_up_at' => $sub->picked_up_at?->toIso8601String(),
                'delivered_at' => $sub->delivered_at?->toIso8601String(),
                'delivery_fault' => $sub->delivery_fault,
            ] : null,
            'can_confirm' => $sub->status->value === 'placed',
            'can_reject' => in_array($sub->status->value, ['placed', 'seller_confirmed'], true),
            'can_pack' => $sub->status->value === 'seller_confirmed',
            'items' => $sub->items->map(fn ($i) => [
                'id' => $i->id,
                'name' => $i->product_name,
                'label' => $i->variant_label,
                'sku' => $i->sku,
                'image_url' => $i->image,
                'unit_price' => $i->unit_price,
                'quantity' => $i->quantity,
                'line_total' => $i->line_total,
            ])->all(),
        ];
    }
}
