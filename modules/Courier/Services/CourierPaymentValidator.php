<?php

namespace Modules\Courier\Services;

use Illuminate\Validation\ValidationException;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Service-Payment-Validator
 *
 * Guards online payment of a courier job before a gateway is opened: the job exists, is the payer's, still
 * awaits payment, and the amount is exactly what it costs. (Same contract as the Food/Grocery validators.)
 */
class CourierPaymentValidator
{
    /** @param array<string, mixed> $request */
    public function normalizePaymentParams(array $request): array
    {
        if (! empty($request['courier_order_id'])) {
            $request['payment_for'] = 'courier';
        }

        return $request;
    }

    /**
     * @param  array<string, mixed>  $request
     *
     * @throws ValidationException
     */
    public function assertCanPay(array $request): void
    {
        if (empty($request['courier_order_id'])) {
            return;
        }

        $order = CourierOrder::query()->find($request['courier_order_id']);

        if (! $order) {
            throw ValidationException::withMessages(['courier_order_id' => 'Order not found.']);
        }
        if ((int) $order->user_id !== (int) ($request['user_id'] ?? 0)) {
            throw ValidationException::withMessages(['courier_order_id' => 'Order does not belong to this user.']);
        }
        if ($order->is_paid) {
            throw ValidationException::withMessages(['courier_order_id' => 'Order is already paid.']);
        }
        if ($order->statusEnum()->isTerminal()) {
            throw ValidationException::withMessages(['courier_order_id' => 'Order is cancelled or completed.']);
        }
        if ($order->status !== CourierOrderStatus::PendingPayment->value || $order->payment_method !== 'online') {
            throw ValidationException::withMessages(['courier_order_id' => 'Order is not awaiting payment.']);
        }
        if (isset($request['amount']) && round((float) $request['amount'], 2) !== round((float) $order->total_price, 2)) {
            throw ValidationException::withMessages(['amount' => 'Payment amount does not match order total.']);
        }
    }
}
