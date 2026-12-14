<?php

namespace Modules\Courier\Services;

use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Service-Cancellation-Fee
 *
 * What a CUSTOMER pays for cancelling a job a driver has already taken. Free while the job is still
 * in the pool, and free for a short window after a driver claims it. Dispatcher and system
 * cancellations never charge the customer.
 *
 * Collected by keeping it out of the wallet refund, so it only applies to wallet-paid jobs: a cash
 * job has taken no money from the customer to keep it from. The fee is platform revenue.
 */
class CourierCancellationFeeService
{
    public function __construct(private readonly CourierSettingsService $settings)
    {
    }

    /** When the free window after a driver took the job ends, or null if there is none (any more) to tell the customer about. */
    public function freeUntil(CourierOrder $order): ?\Illuminate\Support\Carbon
    {
        if (! $this->settings->bool('courier_cancel_fee_enabled', false)
            || ! $order->claimed_by_driver_id || ! $order->claimed_at
            || ! $order->is_paid || ! in_array($order->payment_method, ['wallet', 'online'], true)) {
            return null;
        }

        $until = $order->claimed_at->copy()->addMinutes(max($this->settings->int('courier_cancel_free_minutes', 2), 0));

        return now()->lessThan($until) ? $until : null;
    }

    /** The fee that would be charged if the customer cancelled this order right now. */
    public function feeFor(CourierOrder $order, string $by = CourierOrderService::CANCELLED_BY_CUSTOMER): float
    {
        if ($by !== CourierOrderService::CANCELLED_BY_CUSTOMER
            || ! $this->settings->bool('courier_cancel_fee_enabled', false)
            || ! $order->claimed_by_driver_id
            || ! $order->claimed_at
            || ! $order->is_paid
            || ! in_array($order->payment_method, ['wallet', 'online'], true)) {
            return 0.0;
        }

        $freeUntil = $order->claimed_at->copy()->addMinutes(max($this->settings->int('courier_cancel_free_minutes', 2), 0));
        if (now()->lessThanOrEqualTo($freeUntil)) {
            return 0.0;
        }

        $total = (float) $order->total_price;
        $fee = $total * $this->settings->float('courier_cancel_fee_percent', 20) / 100;
        $fee = max($fee, $this->settings->float('courier_cancel_fee_min', 0));
        $max = $this->settings->float('courier_cancel_fee_max', 0);
        if ($max > 0) {
            $fee = min($fee, $max);
        }

        return round(max(min($fee, $total), 0), 2);
    }
}
