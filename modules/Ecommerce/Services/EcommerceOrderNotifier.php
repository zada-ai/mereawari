<?php

namespace Modules\Ecommerce\Services;

use App\Jobs\Notifications\SendPushNotification;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Database;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceRefundRequest;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-OrderNotifier
 *
 * Tells people about order events. Everything here is best-effort: it runs after the order change has
 * committed and never throws, so a Firebase or push outage cannot fail (or roll back) an order action.
 *
 * Seller side (Firebase realtime, same shape as Grocery's feed so the app can reuse its listener):
 *   ecommerce-store-orders/{storeId}/{subOrderId}   live snapshot while the order needs the seller
 *   ecommerce-store-notifications/{storeId}/{id}    feed entries (new order / customer cancel / expired)
 *   ecommerce-store-stats/{storeId}                 {new_orders, to_pack} counters
 * plus an FCM push for new orders, customer cancellations and expiries. The snapshot never carries the
 * customer's phone number or address. Sellers hear nothing about an order until it is paid for.
 *
 * Customer side:
 *   ecommerce-customer-orders/{userId}/{orderId}    one node per order: payment state, per-seller status and
 *                                                   refund state. It is a signal to re-read the API, never the
 *                                                   source of truth (no addresses, phone numbers or items).
 * plus an FCM push (`push_type: ecommerce_order`) when a seller confirms, rejects or packs, when an order or its
 * payment window expires, and when a refund is paid out or declined.
 */
class EcommerceOrderNotifier
{
    public const NEW_ORDER = 'new_order';

    public const CONFIRMED = 'confirmed';

    public const REJECTED = 'seller_rejected';

    public const PACKED = 'packed';

    public const CANCELLED = 'cancelled';

    public const EXPIRED = 'expired';

    /** Online order placed, waiting for the gateway. Customer feed only. */
    public const PAYMENT_PENDING = 'payment_pending';

    /** The customer abandoned an unpaid order. Customer feed only (the seller never saw it). */
    public const PAYMENT_CANCELLED = 'payment_cancelled';

    /** The payment window ran out. Customer only. */
    public const PAYMENT_EXPIRED = 'payment_expired';

    public const ADMIN_CANCELLED = 'admin_cancelled';

    // Delivery by courier (values equal the sub-order status they announce).
    public const AWAITING_COURIER = 'awaiting_courier';

    public const COURIER_ASSIGNED = 'courier_assigned';

    public const OUT_FOR_DELIVERY = 'out_for_delivery';

    public const DELIVERED = 'delivered';

    public const DELIVERY_FAILED = 'delivery_failed';

    public const RETURNING = 'returning_to_seller';

    public const RETURNED = 'returned_to_seller';

    public const COURIER_UNAVAILABLE = 'courier_unavailable';

    public const REFUND_COMPLETED = 'refund_completed';

    public const REFUND_DECLINED = 'refund_declined';

    /** Statuses whose live snapshot is removed: the seller has nothing left to do with them. */
    private const SNAPSHOT_REMOVED_ON = [self::PACKED, self::REJECTED, self::CANCELLED, self::EXPIRED];

    /** Seller feed + push for these events. */
    private const SELLER_ALERTS = [self::NEW_ORDER, self::CANCELLED, self::EXPIRED];

    /** Courier-stage events the seller hears about (feed entry + push), without touching the order snapshot. */
    private const SELLER_COURIER_ALERTS = [self::COURIER_ASSIGNED, self::DELIVERED, self::DELIVERY_FAILED, self::COURIER_UNAVAILABLE, self::RETURNED, self::ADMIN_CANCELLED];


    /** Events the seller is never told about (they concern an order that has not reached them). */
    private const CUSTOMER_ONLY = [self::PAYMENT_PENDING, self::PAYMENT_CANCELLED, self::PAYMENT_EXPIRED, self::REFUND_COMPLETED, self::REFUND_DECLINED, self::AWAITING_COURIER, self::RETURNING, self::OUT_FOR_DELIVERY];

    /** Customer push for these events (their own cancellation needs no push). */
    private const CUSTOMER_ALERTS = [self::CONFIRMED, self::REJECTED, self::PACKED, self::EXPIRED, self::PAYMENT_EXPIRED, self::OUT_FOR_DELIVERY, self::DELIVERED, self::DELIVERY_FAILED, self::COURIER_UNAVAILABLE, self::ADMIN_CANCELLED];

    public function __construct(private readonly EcommerceOrderService $orders)
    {
    }

    /** One call per committed change to one seller's share. Never throws. */
    public function handle(EcommerceSubOrder $sub, string $type): void
    {
        try {
            $sub->loadMissing(['order.user', 'items', 'store.user']);

            if (in_array($type, self::SELLER_COURIER_ALERTS, true)) {
                if ($this->sellerFeedEnabled()) {
                    $this->publishSellerFeedEntry($sub, $type);
                }
                $this->pushSeller($sub, $type);
            } elseif (! in_array($type, self::CUSTOMER_ONLY, true)) {
                if ($this->sellerFeedEnabled()) {
                    $this->publishToSeller($sub, $type);
                }
                if (in_array($type, self::SELLER_ALERTS, true)) {
                    $this->pushSeller($sub, $type);
                }
            }
            if (in_array($type, self::CUSTOMER_ALERTS, true)) {
                $this->pushCustomer($sub->order, $sub, $type);
            }
            $this->publishToCustomer($sub->order);
        } catch (\Throwable $e) {
            Log::warning('Ecommerce order notification failed', ['sub_order_id' => $sub->id, 'type' => $type, 'message' => $e->getMessage()]);
        }
    }

    /** A change to the order as a whole (placed awaiting payment, paid). Updates the customer's feed once. */
    public function handleOrder(EcommerceOrder $order, string $type): void
    {
        try {
            $this->publishToCustomer($order);
        } catch (\Throwable $e) {
            Log::warning('Ecommerce order notification failed', ['order_id' => $order->id, 'type' => $type, 'message' => $e->getMessage()]);
        }
    }

    /** A gateway refund was paid out or declined by an admin. */
    public function handleRefund(EcommerceRefundRequest $refund): void
    {
        try {
            $order = EcommerceOrder::query()->with(['user', 'subOrders.store', 'subOrders.refundRequests'])->find($refund->ecommerce_order_id);
            if (! $order) {
                return;
            }
            $this->publishToCustomer($order);

            $customer = $order->user;
            if ($customer && ! empty($customer->fcm_token)) {
                $done = $refund->status === EcommerceRefundRequest::COMPLETED;
                $this->dispatchPush(
                    $customer,
                    $done ? 'Refund processed' : 'Refund update',
                    $done
                        ? 'Your refund of '.number_format((float) $refund->refund_amount, 2)." for order {$order->order_no} has been sent to your payment method."
                        : "We could not process the refund for order {$order->order_no}. Please contact support.",
                    $done ? self::REFUND_COMPLETED : self::REFUND_DECLINED,
                    $order->id,
                    (string) ($refund->ecommerce_sub_order_id ?? '')
                );
            }
        } catch (\Throwable $e) {
            Log::warning('Ecommerce refund notification failed', ['refund_id' => $refund->id, 'message' => $e->getMessage()]);
        }
    }

    /**
     * A change to a customer return. Pushes the customer and the seller what they need at that step (codes at the
     * moment they are used), writes a seller feed entry, and refreshes the customer's order node.
     */
    public function handleReturn(\Modules\Ecommerce\Models\EcommerceReturnRequest $return, string $kind): void
    {
        try {
            $sub = EcommerceSubOrder::query()->with(['order.user', 'store.user'])->find($return->ecommerce_sub_order_id);
            if (! $sub) {
                return;
            }
            $no = $sub->sub_order_no;
            $money = number_format((float) $return->refund_amount, 2);
            $debit = number_format((float) $return->seller_debit + (float) $return->seller_shipping_debit, 2);
            $driver = $return->driver_name ?: 'A courier';
            $seller = $sub->store?->name ?: 'The seller';

            // kind => [seller title, seller body, customer title, customer body] (null = nobody is told)
            $copy = match ($kind) {
                'requested' => [['Return requested', "A customer asked to return items from order {$no}. Please answer within ".\Modules\Ecommerce\Services\EcommerceReturnService::decisionHours().' hours.'], null],
                'approved' => [
                    $return->approved_by === 'seller' ? null : ['Return approved', "A return for order {$no} was approved. A courier will bring the goods back to you."],
                    ['Return approved', "Your return {$return->return_no} is approved. We are arranging a pickup."],
                ],
                'rejected' => [null, ['Return declined', "{$seller} declined return {$return->return_no}: {$return->reject_reason}. You can ask support to review it for ".\Modules\Ecommerce\Services\EcommerceReturnService::appealDays().' days.']],
                'pickup_scheduled' => [null, ['Pickup scheduled', "{$driver} will collect return {$return->return_no}. Pickup code: {$return->pickup_code}."]],
                'pickup_unavailable' => [null, ['Still finding a courier', "We have not found a courier for return {$return->return_no} yet. You can wait or cancel the return."]],
                'picked_up' => [['Return on its way', "Return {$return->return_no} is coming back to you. Receive code: {$return->receive_code}."], ['Return on its way', "Return {$return->return_no} was collected and is on its way to {$seller}."]],
                'received' => [['Return arrived', "Return {$return->return_no} for order {$no} is back. Check the goods and confirm to release the refund."], ['Return received', "{$seller} received return {$return->return_no}. Your refund follows after their check."]],
                'refunded' => [['Return accepted', "Return {$return->return_no} was refunded. {$debit} was deducted from your earnings."], ['Refund sent', "{$money} for return {$return->return_no} was added to your wallet."]],
                'disputed' => [['Return with support', "Return {$return->return_no} is being reviewed by support."], ['Return with support', "Support is reviewing return {$return->return_no}. We will update you."]],
                'admin_rejected' => [null, ['Return declined', "Support reviewed return {$return->return_no} and could not approve it."]],
                'cancelled' => [['Return cancelled', "The customer cancelled return {$return->return_no}."], null],
                'lapsed' => [['Return closed', "The pickup for return {$return->return_no} did not happen."], ['Pickup missed', "We could not collect return {$return->return_no}, so it was closed. You can request it again while the return period lasts."]],
                default => [null, null],
            };
            [$sellerCopy, $customerCopy] = $copy;

            if ($sellerCopy) {
                if ($this->sellerFeedEnabled()) {
                    $this->publishReturnFeedEntry($sub, 'return_'.$kind, $sellerCopy[0], $sellerCopy[1], $return->id);
                }
                $owner = $sub->store?->user;
                if ($owner && ! empty($owner->fcm_token)) {
                    dispatch(new SendPushNotification($owner, $sellerCopy[0], $sellerCopy[1], [
                        'type' => 'return_'.$kind,
                        'order_id' => (string) $sub->id,
                        'return_id' => (string) $return->id,
                        'store_id' => (string) $sub->ecommerce_store_id,
                        'vertical' => 'ecommerce',
                    ]));
                }
            }
            $customer = $sub->order?->user;
            if ($customerCopy && $customer && ! empty($customer->fcm_token)) {
                $this->dispatchPush($customer, $customerCopy[0], $customerCopy[1], 'ecommerce_return_'.$kind, $sub->order->id, (string) $sub->id);
            }
            $this->publishToCustomer($sub->order);
        } catch (\Throwable $e) {
            Log::warning('Ecommerce return notification failed', ['return_id' => $return->id, 'kind' => $kind, 'message' => $e->getMessage()]);
        }
    }

    private function publishReturnFeedEntry(EcommerceSubOrder $sub, string $type, string $title, string $body, int $returnId): void
    {
        $storeId = (int) $sub->ecommerce_store_id;
        $eventId = Str::uuid()->toString();
        $this->firebase(fn () => app(Database::class)->getReference("ecommerce-store-notifications/{$storeId}/{$eventId}")->set([
            'id' => $eventId,
            'type' => $type,
            'order_id' => $sub->id,
            'return_id' => $returnId,
            'order_no' => $sub->sub_order_no,
            'title' => $title,
            'body' => $body,
            'read' => false,
            'placed_at' => $this->nowMs(),
            'updated_at' => $this->nowMs(),
        ]), "ecommerce-store-notifications/{$storeId}/{$eventId}");
    }

    // ------------------------------------------------------------ seller

    private function publishToSeller(EcommerceSubOrder $sub, string $type): void
    {
        $storeId = (int) $sub->ecommerce_store_id;
        $database = app(Database::class);

        $this->firebase(function () use ($database, $sub, $storeId, $type) {
            $ref = $database->getReference("ecommerce-store-orders/{$storeId}/{$sub->id}");
            if (in_array($type, self::SNAPSHOT_REMOVED_ON, true)) {
                $ref->remove();

                return;
            }
            $ref->set([
                'order_id' => $sub->id,
                'order_no' => $sub->sub_order_no,
                'status' => $sub->status->value,
                'status_label' => $sub->status->label(),
                'total_price' => (float) $sub->total,
                'event_type' => $type,
                'placed_at' => $sub->order->placed_at?->getTimestampMs() ?? $this->nowMs(),
                'confirm_by' => $sub->seller_confirm_by?->getTimestampMs(),
                'customer_name' => $sub->order->contact_name,
                'items_count' => $sub->items->sum('quantity'),
                'updated_at' => $this->nowMs(),
            ]);
        }, "ecommerce-store-orders/{$storeId}/{$sub->id}");

        if (in_array($type, self::SELLER_ALERTS, true)) {
            [$title, $body] = $this->sellerCopy($sub, $type);
            $eventId = Str::uuid()->toString();
            $this->firebase(fn () => $database->getReference("ecommerce-store-notifications/{$storeId}/{$eventId}")->set([
                'id' => $eventId,
                'type' => $type,
                'order_id' => $sub->id,
                'order_no' => $sub->sub_order_no,
                'title' => $title,
                'body' => $body,
                'read' => false,
                'placed_at' => $sub->order->placed_at?->getTimestampMs() ?? $this->nowMs(),
                'updated_at' => $this->nowMs(),
            ]), "ecommerce-store-notifications/{$storeId}/{$eventId}");
        }

        $counts = $this->orders->counts($storeId);
        $this->firebase(fn () => $database->getReference("ecommerce-store-stats/{$storeId}")->set([
            'new_orders' => $counts['new'],
            'to_pack' => $counts['to_pack'],
            'updated_at' => $this->nowMs(),
        ]), "ecommerce-store-stats/{$storeId}");
    }

    /** A feed entry for the seller's bell, plus fresh counters; the live order snapshot is left alone. */
    private function publishSellerFeedEntry(EcommerceSubOrder $sub, string $type): void
    {
        $storeId = (int) $sub->ecommerce_store_id;
        [$title, $body] = $this->sellerCopy($sub, $type);
        $eventId = Str::uuid()->toString();
        $this->firebase(fn () => app(Database::class)->getReference("ecommerce-store-notifications/{$storeId}/{$eventId}")->set([
            'id' => $eventId,
            'type' => $type,
            'order_id' => $sub->id,
            'order_no' => $sub->sub_order_no,
            'title' => $title,
            'body' => $body,
            'read' => false,
            'placed_at' => $sub->order->placed_at?->getTimestampMs() ?? $this->nowMs(),
            'updated_at' => $this->nowMs(),
        ]), "ecommerce-store-notifications/{$storeId}/{$eventId}");
    }

    private function pushSeller(EcommerceSubOrder $sub, string $type): void
    {
        $owner = $sub->store?->user;
        if (! $owner || empty($owner->fcm_token)) {
            return;
        }
        [$title, $body] = $this->sellerCopy($sub, $type);

        dispatch(new SendPushNotification($owner, $title, $body, [
            'type' => $type,
            'order_id' => (string) $sub->id,
            'store_id' => (string) $sub->ecommerce_store_id,
            'vertical' => 'ecommerce',
        ]));
    }

    /** @return array{0: string, 1: string} */
    private function sellerCopy(EcommerceSubOrder $sub, string $type): array
    {
        return match ($type) {
            self::NEW_ORDER => ['New order received', "Order {$sub->sub_order_no} is waiting for your confirmation."],
            self::CANCELLED => ['Order cancelled', "The customer cancelled order {$sub->sub_order_no}."],
            self::ADMIN_CANCELLED => ['Order cancelled', "Order {$sub->sub_order_no} was cancelled by support."],
            self::COURIER_ASSIGNED => ['Courier on the way', ($sub->driver_name ?: 'A courier')." is coming for order {$sub->sub_order_no}. Pickup code: {$sub->pickup_code}."],
            self::DELIVERED => ['Order delivered', "Order {$sub->sub_order_no} was delivered to the customer."],
            self::DELIVERY_FAILED => ['Delivery failed', "Order {$sub->sub_order_no} could not be delivered and is coming back to you."],
            self::COURIER_UNAVAILABLE => ['No courier available', "No courier has taken order {$sub->sub_order_no} yet. Our team has been alerted."],
            self::RETURNED => ['Order returned', "Order {$sub->sub_order_no} is back with you."],
            default => ['Order expired', "Order {$sub->sub_order_no} was not confirmed in time and was cancelled."],
        };
    }

    // ---------------------------------------------------------- customer

    private function pushCustomer(EcommerceOrder $order, EcommerceSubOrder $sub, string $type): void
    {
        $customer = $order->user;
        if (! $customer || empty($customer->fcm_token)) {
            return;
        }
        $seller = $sub->store?->name ?: 'The seller';
        $refunded = $sub->refunded_amount > 0;
        $refundNote = $refunded ? ' Your payment was refunded to your wallet.' : '';
        $queued = $order->payment_method === 'online' && $order->is_paid && $sub->refundRequests()->exists();
        if ($queued) {
            $refundNote = ' Your refund has been requested and will reach your payment method soon.';
        }

        [$title, $body] = match ($type) {
            self::CONFIRMED => ['Order confirmed', "{$seller} confirmed your order {$sub->sub_order_no}."],
            self::PACKED => ['Order packed', "{$seller} packed your order {$sub->sub_order_no}. It is ready for delivery."],
            self::REJECTED => ['Order declined', "{$seller} could not fulfil order {$sub->sub_order_no}.".$refundNote],
            self::PAYMENT_EXPIRED => ['Payment window ended', "Order {$order->order_no} was released because the payment was not completed."],
            self::OUT_FOR_DELIVERY => ['Out for delivery', "{$seller}'s parcel for order {$sub->sub_order_no} is on its way.".($sub->delivery_code && EcommerceCourierService::deliveryCodeEnabled() ? " Delivery code: {$sub->delivery_code}." : '')],
            self::DELIVERED => ['Order delivered', "Order {$sub->sub_order_no} from {$seller} was delivered."],
            self::DELIVERY_FAILED => ['Delivery failed', "Order {$sub->sub_order_no} could not be delivered.".($sub->delivery_fault === 'customer' ? ' Your items were refunded; the delivery charge was kept.' : ' You have been refunded in full.')],
            self::COURIER_UNAVAILABLE => ['Still finding a courier', "We haven't found a courier for order {$sub->sub_order_no} yet. You can wait or cancel for a full refund."],
            self::ADMIN_CANCELLED => ['Order cancelled', "Order {$sub->sub_order_no} was cancelled by support.".$refundNote],
            default => ['Order cancelled', "{$seller} did not confirm order {$sub->sub_order_no} in time.".$refundNote],
        };

        $this->dispatchPush($customer, $title, $body, 'ecommerce_'.$type, $order->id, (string) $sub->id);
    }

    private function dispatchPush($customer, string $title, string $body, string $type, string $orderId, string $subOrderId): void
    {
        dispatch(new SendPushNotification($customer, $title, $body, [
            // The customer app routes taps on `push_type`.
            'push_type' => 'ecommerce_order',
            'type' => $type,
            'order_id' => $orderId,
            'sub_order_id' => $subOrderId,
            'vertical' => 'ecommerce',
        ]));
    }

    /**
     * One node per order under the customer's id. Deliberately small and free of personal data: the app
     * treats any change as "re-read the order from the API".
     */
    private function publishToCustomer(EcommerceOrder $order): void
    {
        $order->load(['subOrders.refundRequests', 'subOrders.returns']);
        $userId = (int) $order->user_id;
        $path = "ecommerce-customer-orders/{$userId}/{$order->id}";
        $summary = EcommerceOrderPresenter::summary($order);

        $this->firebase(fn () => app(Database::class)->getReference($path)->set([
            'order_id' => $order->id,
            'order_no' => $order->order_no,
            'payment_method' => $order->payment_method,
            'is_paid' => (bool) $order->is_paid,
            'payment_due' => EcommerceOrderPresenter::paymentDue($order),
            'status' => $summary['status'],
            'status_label' => $summary['label'],
            'refunded_total' => (float) $order->refunded_total,
            'subs' => $order->subOrders->mapWithKeys(fn (EcommerceSubOrder $s) => [(string) $s->id => [
                'status' => $s->status->value,
                'refunded' => (float) $s->refunded_amount,
                'refund_pending' => $s->refundRequests->contains('status', EcommerceRefundRequest::REQUESTED),
                'return' => $s->returns->sortByDesc('id')->first()?->status->value,
            ]])->all(),
            'updated_at' => $this->nowMs(),
        ]), $path);
    }

    // ----------------------------------------------------------- helpers

    private function sellerFeedEnabled(): bool
    {
        $setting = get_settings('ecommerce_store_notifications_enabled');

        return $setting === null || $setting === '' || (int) $setting === 1;
    }

    private function firebase(callable $write, string $path): void
    {
        try {
            $write();
        } catch (\Throwable $e) {
            Log::warning('Ecommerce Firebase write failed', ['path' => $path, 'message' => $e->getMessage()]);
        }
    }

    private function nowMs(): int
    {
        return (int) round(microtime(true) * 1000);
    }
}
