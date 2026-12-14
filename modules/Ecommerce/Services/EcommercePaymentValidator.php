<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\EcommerceOrder;

/**
 * @group Ecommerce-Service-Payment-Validator
 *
 * Guards the start of an online payment for a marketplace order (called by the shared payment helper before
 * a gateway request is created): the order must be the caller's, still awaiting payment, inside its payment
 * window, and the amount must be exactly what is still due.
 */
class EcommercePaymentValidator
{
    /**
     * @param  array<string, mixed>  $request
     *
     * @throws ValidationException
     */
    public function assertCanPay(array $request): void
    {
        if (empty($request['ecommerce_order_id'])) {
            return;
        }

        $order = EcommerceOrder::query()->with('subOrders')->find($request['ecommerce_order_id']);

        if (! $order) {
            throw ValidationException::withMessages(['ecommerce_order_id' => 'Order not found.']);
        }
        if ((int) $order->user_id !== (int) ($request['user_id'] ?? 0)) {
            throw ValidationException::withMessages(['ecommerce_order_id' => 'Order does not belong to this user.']);
        }
        if ($order->is_paid) {
            throw ValidationException::withMessages(['ecommerce_order_id' => 'Order is already paid.']);
        }
        if ($order->payment_method !== 'online') {
            throw ValidationException::withMessages(['ecommerce_order_id' => 'This order is not paid online.']);
        }

        $due = EcommerceOrderPresenter::amountDue($order);
        if ($due <= 0) {
            throw ValidationException::withMessages(['ecommerce_order_id' => 'Order is not awaiting payment.']);
        }
        if ($order->payment_expires_at && $order->payment_expires_at->isPast()) {
            throw ValidationException::withMessages(['ecommerce_order_id' => 'The payment time for this order has ended.']);
        }
        if (isset($request['amount']) && round((float) $request['amount'], 2) !== $due) {
            throw ValidationException::withMessages(['amount' => 'Payment amount does not match the amount due.']);
        }
    }

    /**
     * Tag payment_for as ecommerce when an ecommerce_order_id is present.
     *
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    public function normalizePaymentParams(array $request): array
    {
        if (! empty($request['ecommerce_order_id'])) {
            $request['payment_for'] = 'ecommerce';
        }

        return $request;
    }
}
