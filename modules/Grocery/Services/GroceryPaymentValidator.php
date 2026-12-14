<?php

namespace Modules\Grocery\Services;

use Illuminate\Validation\ValidationException;
use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Grocery\Models\GroceryOrder;

/**
 * @group Grocery-Service-Payment-Validator
 *
 * Guard online payment initiation for pending grocery orders (API payment gateway).
 */
class GroceryPaymentValidator
{
    /**
     * Ensure the grocery order exists, belongs to the user, and awaits payment.
     *
     * @param  array<string, mixed>  $request
     */
    public function assertCanPay(array $request): void
    {
        if (empty($request['grocery_order_id'])) {
            return;
        }

        $order = GroceryOrder::query()->find($request['grocery_order_id']);

        if (! $order) {
            throw ValidationException::withMessages(['grocery_order_id' => 'Order not found.']);
        }

        if ((int) $order->user_id !== (int) ($request['user_id'] ?? 0)) {
            throw ValidationException::withMessages(['grocery_order_id' => 'Order does not belong to this user.']);
        }

        if ($order->is_paid) {
            throw ValidationException::withMessages(['grocery_order_id' => 'Order is already paid.']);
        }

        if ($order->status?->isCancelled() || $order->status?->isTerminal()) {
            throw ValidationException::withMessages(['grocery_order_id' => 'Order is cancelled or completed.']);
        }

        if ($order->status !== GroceryOrderStatus::PendingPayment) {
            throw ValidationException::withMessages(['grocery_order_id' => 'Order is not awaiting payment.']);
        }

        if (isset($request['amount']) && round((float) $request['amount'], 2) !== round((float) $order->total_price, 2)) {
            throw ValidationException::withMessages(['amount' => 'Payment amount does not match order total.']);
        }
    }

    /**
     * Tag payment_for as grocery when a grocery_order_id is present.
     *
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    public function normalizePaymentParams(array $request): array
    {
        if (! empty($request['grocery_order_id'])) {
            $request['payment_for'] = 'grocery';
        }

        return $request;
    }
}
