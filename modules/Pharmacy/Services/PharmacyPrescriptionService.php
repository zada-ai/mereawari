<?php

namespace Modules\Pharmacy\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyOrderItem;
use Modules\Pharmacy\Models\PharmacyPrescription;
use Modules\Pharmacy\Models\PharmacyPrescriptionItem;

/**
 * @group Pharmacy-Service-Prescription
 *
 * Prescription upload + verification, and the Rx-hold guard on the order lifecycle:
 * Placed -> (order has an unresolved requires_prescription item? AwaitingRxVerification : left alone),
 * resolving back to StoreAccepted (or terminal RxRejected if every item is rejected) once every
 * prescription on the order has been reviewed. A partial approval (quantity_approved < quantity_requested)
 * is recorded on the prescription item but, for v1, does not split the order line's price/quantity —
 * only a full rejection (quantity_approved = 0) removes the order line from the total. This mirrors the
 * "deferred precision" pattern the rest of this build has flagged elsewhere (e.g. stock-locking strategy).
 */
class PharmacyPrescriptionService
{
    /**
     * Record a new prescription upload against a cart (pre-checkout) or an order (post-checkout).
     *
     * @param  array<int, array{pharmacy_product_id: int, quantity_requested: int}>  $items
     */
    public function upload(User $user, string $filePath, ?int $cartId, ?string $orderId, array $items): PharmacyPrescription
    {
        return DB::transaction(function () use ($user, $filePath, $cartId, $orderId, $items) {
            $prescription = PharmacyPrescription::create([
                'user_id' => $user->id,
                'pharmacy_cart_id' => $cartId,
                'pharmacy_order_id' => $orderId,
                'file_path' => $filePath,
                'status' => PharmacyPrescription::STATUS_PENDING,
            ]);

            foreach ($items as $item) {
                PharmacyPrescriptionItem::create([
                    'pharmacy_prescription_id' => $prescription->id,
                    'pharmacy_product_id' => $item['pharmacy_product_id'],
                    'quantity_requested' => $item['quantity_requested'] ?? 1,
                ]);
            }

            return $prescription->fresh('items.product');
        });
    }

    /** Whether this order has any active item requiring a prescription with no resolved coverage yet. */
    public function hasUnresolvedItems(PharmacyOrder $order): bool
    {
        $rxProductIds = $order->items()
            ->where('status', PharmacyOrderItem::STATUS_ACTIVE)
            ->whereHas('product', fn ($q) => $q->where('requires_prescription', true))
            ->pluck('pharmacy_product_id');

        if ($rxProductIds->isEmpty()) {
            return false;
        }

        $resolvedProductIds = PharmacyPrescriptionItem::query()
            ->whereHas('prescription', fn ($q) => $q->where('pharmacy_order_id', $order->id))
            ->whereNotNull('quantity_approved')
            ->pluck('pharmacy_product_id');

        return $rxProductIds->diff($resolvedProductIds)->isNotEmpty();
    }

    /**
     * Guard applied right after an order becomes Placed (checkout, or a payment webhook settling
     * an online order): hold it for prescription review if it needs one.
     */
    public function holdIfPrescriptionRequired(PharmacyOrder $order): PharmacyOrder
    {
        if ($order->status !== PharmacyOrderStatus::Placed) {
            return $order;
        }

        if ($this->hasUnresolvedItems($order)) {
            $order->update(['status' => PharmacyOrderStatus::AwaitingRxVerification]);

            return $order->fresh(['user', 'items.product']);
        }

        return $order;
    }

    /**
     * Review one prescription: apply per-item approve/reject decisions, then resolve the order
     * if every prescription on it is now fully reviewed.
     *
     * @param  array<int, int>  $approvals  [prescription_item_id => quantity_approved]
     */
    public function review(PharmacyPrescription $prescription, array $approvals, int $reviewerUserId, ?string $rejectionReason = null): PharmacyPrescription
    {
        return DB::transaction(function () use ($prescription, $approvals, $reviewerUserId, $rejectionReason) {
            $items = $prescription->items()->get()->keyBy('id');
            $anyApproved = false;
            $allExplicitlyReviewed = true;

            foreach ($items as $item) {
                if (! array_key_exists($item->id, $approvals)) {
                    $allExplicitlyReviewed = false;

                    continue;
                }

                $approvedQty = max(0, min((int) $approvals[$item->id], $item->quantity_requested));
                $item->update(['quantity_approved' => $approvedQty]);

                if ($approvedQty > 0) {
                    $anyApproved = true;
                }
            }

            if (! $allExplicitlyReviewed) {
                abort(422, 'Every item on the prescription must be reviewed (approved or rejected).');
            }

            $prescription->update([
                'status' => $anyApproved ? PharmacyPrescription::STATUS_VERIFIED : PharmacyPrescription::STATUS_REJECTED,
                'verified_by' => $reviewerUserId,
                'verified_at' => now(),
                'rejection_reason' => $anyApproved ? null : $rejectionReason,
            ]);

            if ($prescription->pharmacy_order_id) {
                $this->resolveOrderIfComplete(PharmacyOrder::query()->find($prescription->pharmacy_order_id));
            }

            return $prescription->fresh('items');
        });
    }

    /** After a prescription review, advance the order out of AwaitingRxVerification once nothing is left unresolved. */
    public function resolveOrderIfComplete(?PharmacyOrder $order): void
    {
        if (! $order || $order->status !== PharmacyOrderStatus::AwaitingRxVerification) {
            return;
        }

        if ($this->hasUnresolvedItems($order)) {
            return;
        }

        $rejectedProductIds = PharmacyPrescriptionItem::query()
            ->whereHas('prescription', fn ($q) => $q->where('pharmacy_order_id', $order->id))
            ->where('quantity_approved', 0)
            ->pluck('pharmacy_product_id');

        $activeItems = $order->items()->where('status', PharmacyOrderItem::STATUS_ACTIVE)->get();
        $remainingValue = (float) $activeItems->sum('price');
        $rejectedValue = 0.0;

        foreach ($activeItems as $item) {
            if ($rejectedProductIds->contains($item->pharmacy_product_id)) {
                $rejectedValue += (float) $item->price;
                $item->update(['status' => PharmacyOrderItem::STATUS_CANCELLED]);
            }
        }

        $remainingValue -= $rejectedValue;

        if ($remainingValue <= 0.0) {
            $order->update(['status' => PharmacyOrderStatus::RxRejected]);
            app(PharmacyOrderRefundService::class)->processRefund($order->fresh(), PharmacyOrderRefundService::CANCELLED_BY_STORE, 0.0);
            app(PharmacyStoreNotificationService::class)->notifyStatusChange($order->fresh(['user', 'items.product']));

            return;
        }

        if ($rejectedValue > 0) {
            $order->update([
                'base_price' => max(0, $order->base_price - $rejectedValue),
                'total_price' => max(0, $order->total_price - $rejectedValue),
                'store_price' => max(0, $order->store_price - $rejectedValue),
            ]);
        }

        $order->update(['status' => PharmacyOrderStatus::StoreAccepted]);
        $order = $order->fresh(['user', 'items.product']);
        app(PharmacyOrderDriverDispatchService::class)->onStoreAccepted($order);
        app(PharmacyStoreNotificationService::class)->notifyStatusChange($order);
    }
}
