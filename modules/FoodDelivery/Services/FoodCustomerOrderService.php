<?php

namespace Modules\FoodDelivery\Services;

use App\Models\User;
use Illuminate\Validation\ValidationException;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodOrder;

/**
 * @group Food-Service-Customer-Order
 *
 * Customer-facing order lookup and cancel flows for API / user-web (plus system unpaid/unaccepted cancels).
 */
class FoodCustomerOrderService
{
    /**
     * FoodCustomerOrderService constructor.
     *
     * @param FoodOrderRefundService $refunds
     * @param FoodCancellationService $cancellations
     */
    public function __construct(
        private readonly FoodOrderRefundService $refunds,
        private readonly FoodCancellationService $cancellations,
    ) {}

    /**
     * Load an order owned by the user with store and items.
     */
    public function findForUser(User $user, string $orderId): FoodOrder
    {
        return FoodOrder::query()
            ->where('user_id', $user->id)
            ->with(['store', 'items.menuItem'])
            ->findOrFail($orderId);
    }

    /**
     * Customer-initiated cancel with optional reason and idempotency key.
     */
    public function cancelByUser(
        User $user,
        string $orderId,
        ?string $reason = null,
        ?string $reasonCode = null,
        ?string $idempotencyKey = null
    ): FoodOrder {
        $order = $this->findForUser($user, $orderId);

        if ($order->status?->isCancelled()) {
            throw ValidationException::withMessages([
                'order' => 'This order is already cancelled.',
            ]);
        }

        return $this->cancellations->executeCancel(
            $order,
            FoodOrderRefundService::CANCELLED_BY_USER,
            FoodOrderStatus::CancelledByUser,
            $reasonCode,
            $reason,
            $idempotencyKey
        );
    }

    /**
     * System auto-cancel when pending online payment times out.
     */
    public function cancelUnpaidBySystem(FoodOrder $order): FoodOrder
    {
        if ($order->status !== FoodOrderStatus::PendingPayment || $order->is_paid) {
            return $order;
        }

        app(FoodCustomerNotificationService::class)->notifyPaymentFailed($order);

        return $this->cancellations->executeCancel(
            $order,
            FoodOrderRefundService::CANCELLED_BY_AUTO,
            FoodOrderStatus::AutoCancelled,
            'sys_unpaid',
            'Payment timeout'
        );
    }

    /**
     * System auto-cancel when the store does not accept in time.
     */
    public function cancelUnacceptedBySystem(FoodOrder $order): FoodOrder
    {
        if ($order->status !== FoodOrderStatus::Placed) {
            return $order;
        }

        return $this->cancellations->executeCancel(
            $order,
            FoodOrderRefundService::CANCELLED_BY_AUTO,
            FoodOrderStatus::AutoCancelled,
            'sys_unaccepted',
            'Restaurant did not accept in time'
        );
    }
}
