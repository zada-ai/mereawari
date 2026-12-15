<?php

namespace Modules\FoodDelivery\Services;

use App\Models\Payment\PaymentRequest;
use Illuminate\Validation\ValidationException;
use Kreait\Firebase\Contract\Database;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodOrder;

/**
 * @group Food-Service-Payment-Validator
 *
 * Guard online payment initiation for pending food orders (API payment gateway).
 */
class FoodPaymentValidator
{
    /**
     * Ensure the food order exists, belongs to the user, and awaits payment.
     *
     * @param  array<string, mixed>  $request
     */
    public function assertCanPay(array $request): void
    {
        if (empty($request['food_order_id'])) {
            return;
        }

        $order = FoodOrder::query()->find($request['food_order_id']);

        if (! $order) {
            throw ValidationException::withMessages(['food_order_id' => 'Order not found.']);
        }

        if ((int) $order->user_id !== (int) ($request['user_id'] ?? 0)) {
            throw ValidationException::withMessages(['food_order_id' => 'Order does not belong to this user.']);
        }

        if ($order->is_paid) {
            throw ValidationException::withMessages(['food_order_id' => 'Order is already paid.']);
        }

        if ($order->status === FoodOrderStatus::CancelledByUser
            || $order->status === FoodOrderStatus::CancelledByStore
            || $order->status === FoodOrderStatus::CancelledByDriver
            || $order->status === FoodOrderStatus::CancelledByAdmin
            || $order->status === FoodOrderStatus::AutoCancelled
            || $order->status === FoodOrderStatus::FailedDelivery
            || $order->status?->isTerminal()) {
            throw ValidationException::withMessages(['food_order_id' => 'Order is cancelled or completed.']);
        }

        if ($order->status !== FoodOrderStatus::PendingPayment) {
            throw ValidationException::withMessages(['food_order_id' => 'Order is not awaiting payment.']);
        }

        if (isset($request['amount']) && round((float) $request['amount'], 2) !== round((float) $order->total_price, 2)) {
            throw ValidationException::withMessages(['amount' => 'Payment amount does not match order total.']);
        }
    }

    /**
     * Tag payment_for as food when a food_order_id is present.
     *
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    public function normalizePaymentParams(array $request): array
    {
        if (! empty($request['food_order_id'])) {
            $request['payment_for'] = 'food';
        }

        return $request;
    }
}
