<?php

namespace Modules\Pharmacy\Services;

use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Models\PharmacyOrder;

/**
 * @group Pharmacy-Service-Customer-Order
 *
 * Customer-facing order lookup and cancel flows (plus system unaccepted cancels).
 */
class PharmacyCustomerOrderService
{
    public function __construct(private readonly PharmacyCancellationService $cancellations)
    {
    }

    public function findForUser(User $user, string $orderId): PharmacyOrder
    {
        return PharmacyOrder::query()
            ->where('user_id', $user->id)
            ->with(['store', 'items.product'])
            ->findOrFail($orderId);
    }

    /**
     * @return LengthAwarePaginator<PharmacyOrder>
     */
    public function paginateForUser(User $user, int $page = 1, int $perPage = 15): LengthAwarePaginator
    {
        $perPage = min(max($perPage, 1), 50);

        return PharmacyOrder::query()
            ->where('user_id', $user->id)
            ->where('status', '!=', PharmacyOrderStatus::PendingPayment)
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
    ): PharmacyOrder {
        $order = $this->findForUser($user, $orderId);

        if ($order->status?->isCancelled()) {
            throw ValidationException::withMessages(['order' => 'This order is already cancelled.']);
        }

        return $this->cancellations->executeCancel(
            $order,
            PharmacyOrderRefundService::CANCELLED_BY_USER,
            PharmacyOrderStatus::CancelledByUser,
            $reasonCode,
            $reason,
            $idempotencyKey
        );
    }

    /** System auto-cancel when the store does not accept in time. */
    public function cancelUnacceptedBySystem(PharmacyOrder $order): PharmacyOrder
    {
        if ($order->status !== PharmacyOrderStatus::Placed) {
            return $order;
        }

        return $this->cancellations->executeCancel(
            $order,
            PharmacyOrderRefundService::CANCELLED_BY_AUTO,
            PharmacyOrderStatus::AutoCancelled,
            'sys_unaccepted',
            'Store did not accept in time'
        );
    }
}
