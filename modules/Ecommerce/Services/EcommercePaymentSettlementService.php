<?php

namespace Modules\Ecommerce\Services;

use App\Models\Payment\PaymentRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceOrderEvent;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-Payment-Settlement
 *
 * Applies a successful gateway payment to its marketplace order (called by the shared payment pipeline).
 *
 * Idempotent and safe against late or repeated callbacks:
 *   - the order's seller shares and the order row are locked, and an already-paid order is returned untouched
 *     (a gateway may call twice);
 *   - only seller shares still `pending_payment` are released to their sellers. Shares the customer cancelled
 *     or that expired in the meantime stay dead, and the money paid for them is queued as a refund request;
 *   - a payment that finds no live share at all (the whole order expired or was cancelled while the customer
 *     was on the gateway page) queues the full amount for refund instead of reviving the order.
 * Sellers are told only after the commit, and only about shares that were actually released.
 */
class EcommercePaymentSettlementService
{
    public function __construct(private readonly EcommerceRefundService $refunds)
    {
    }

    public function settle(PaymentRequest $payment, Database $database): PaymentRequest
    {
        /** @var list<EcommerceSubOrder> $released */
        $released = [];
        $orderForFeed = null;

        DB::transaction(function () use ($payment, &$released, &$orderForFeed) {
            // Lock order: seller shares first (by id), then the order row. Every other writer (a seller's
            // reject, the customer's cancel, the sweeps, an admin completing a refund) also takes a share
            // lock before touching the order row, so no two of them can wait on each other.
            $subs = EcommerceSubOrder::query()->where('ecommerce_order_id', $payment->ecommerce_order_id)->orderBy('id')->lockForUpdate()->get();
            $order = EcommerceOrder::query()->whereKey($payment->ecommerce_order_id)->lockForUpdate()->first();
            if (! $order || $order->is_paid) {
                return;
            }
            $orderForFeed = $order;

            $pending = $subs->filter(fn (EcommerceSubOrder $s) => $s->status === Status::PendingPayment);
            $paid = round((float) $payment->amount, 2);
            $due = round((float) $pending->sum('total'), 2);

            if ($pending->isEmpty()) {
                // The order died while the customer was paying: keep the money out of the books, give it back.
                $order->update(['is_paid' => true, 'paid_at' => now(), 'payment_expires_at' => null]);
                $this->refunds->queueExcessPayment($order, $payment, $paid, 'Paid after the order was cancelled or expired');
                Log::warning('Ecommerce payment arrived for an order with nothing left to pay', ['order_id' => $order->id, 'payment_id' => $payment->getKey()]);

                return;
            }

            if ($paid + 0.005 < $due) {
                // Never release goods that were not fully paid for; leave the order for an admin to look at.
                Log::error('Ecommerce payment is less than the amount due', ['order_id' => $order->id, 'paid' => $paid, 'due' => $due]);

                return;
            }

            $confirmHours = max((int) (get_settings('ecommerce_seller_confirm_hours') ?: 12), 1);
            foreach ($pending as $sub) {
                $auto = (bool) $sub->store()->value('auto_accept_orders');
                $sub->update([
                    'status' => $auto ? Status::SellerConfirmed : Status::Placed,
                    'confirmed_at' => $auto ? now() : null,
                    'seller_confirm_by' => $auto ? null : now()->addHours($confirmHours),
                ]);
                EcommerceOrderEvent::query()->create([
                    'ecommerce_order_id' => $order->id,
                    'ecommerce_sub_order_id' => $sub->id,
                    'type' => 'placed',
                    'actor' => 'system',
                    'note' => 'Payment received',
                    'meta' => ['auto_accepted' => $auto, 'payment_id' => (string) $payment->getKey()],
                ]);
                $released[] = $sub;
            }

            $order->update(['is_paid' => true, 'paid_at' => now(), 'payment_expires_at' => null]);

            $excess = round($paid - $due, 2);
            if ($excess > 0.005) {
                $this->refunds->queueExcessPayment($order, $payment, $excess, 'Paid for seller shares that were cancelled while paying');
            }
        });

        // Outside the transaction: a failing push or Firebase write must never undo a payment.
        $notifier = app(EcommerceOrderNotifier::class);
        foreach ($released as $sub) {
            $notifier->handle($sub->fresh(['order', 'items', 'store']), EcommerceOrderNotifier::NEW_ORDER);
        }
        if ($released === [] && $orderForFeed) {
            $notifier->handleOrder($orderForFeed->fresh(), 'payment_received');
        }

        return $payment;
    }
}
