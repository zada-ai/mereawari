<?php

namespace Modules\Grocery\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Grocery\Models\GroceryOrder;

/**
 * @group Grocery-Service-Customer-Order
 *
 * Customer-facing order lookup and cancel flows (plus system unaccepted cancels).
 */
class GroceryCustomerOrderService
{
    public function __construct(private readonly GroceryCancellationService $cancellations)
    {
    }

    public function findForUser(User $user, string $orderId): GroceryOrder
    {
        return GroceryOrder::query()
            ->where('user_id', $user->id)
            ->with(['store', 'items.product'])
            ->findOrFail($orderId);
    }

    /**
     * @return LengthAwarePaginator<GroceryOrder>
     */
    public function paginateForUser(User $user, int $page = 1, int $perPage = 15): LengthAwarePaginator
    {
        $perPage = min(max($perPage, 1), 50);

        return GroceryOrder::query()
            ->where('user_id', $user->id)
            ->where('status', '!=', GroceryOrderStatus::PendingPayment)
            ->with(['store:id,name,slug,logo,banner', 'items.product:id,name,image'])
            ->latest()
            ->paginate($perPage, ['*'], 'page', $page);
    }

    public function cancelByUser(
        User $user,
        string $orderId,
        ?string $reason = null,
        ?string $reasonCode = null,
        ?string $idempotencyKey = null
    ): GroceryOrder {
        $order = $this->findForUser($user, $orderId);

        if ($order->status?->isCancelled()) {
            throw ValidationException::withMessages(['order' => 'This order is already cancelled.']);
        }

        return $this->cancellations->executeCancel(
            $order,
            GroceryOrderRefundService::CANCELLED_BY_USER,
            GroceryOrderStatus::CancelledByUser,
            $reasonCode,
            $reason,
            $idempotencyKey
        );
    }

    /** System auto-cancel when the store does not accept in time. */
    public function cancelUnacceptedBySystem(GroceryOrder $order): GroceryOrder
    {
        if ($order->status !== GroceryOrderStatus::Placed) {
            return $order;
        }

        return $this->cancellations->executeCancel(
            $order,
            GroceryOrderRefundService::CANCELLED_BY_AUTO,
            GroceryOrderStatus::AutoCancelled,
            'sys_unaccepted',
            'Store did not accept in time'
        );
    }
}
