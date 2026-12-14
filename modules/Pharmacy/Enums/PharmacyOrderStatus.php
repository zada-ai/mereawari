<?php

namespace Modules\Pharmacy\Enums;

/**
 * @group Pharmacy-Enum-Order-Status
 *
 * Lifecycle statuses for a pharmacy order from payment through delivery, rating, or cancellation.
 */
enum PharmacyOrderStatus: string
{
    /** Awaiting online payment before the order is placed. */
    case PendingPayment = 'pending_payment';
    /** Paid/confirmed; if the order has unresolved prescription items it waits here, otherwise moves straight to StoreAccepted. */
    case Placed = 'placed';
    /** Holding for pharmacist review — order has at least one requires_prescription item with no resolved PharmacyPrescriptionItem yet. */
    case AwaitingRxVerification = 'awaiting_rx_verification';
    /** Store accepted the order (all prescription items resolved, if any). */
    case StoreAccepted = 'store_accepted';
    /** Pharmacist/store staff are preparing (picking + packing) the order. */
    case Dispensing = 'dispensing';
    /** Ready for customer pickup or driver collection. */
    case ReadyForPickup = 'ready_for_pickup';
    /** A driver has been assigned to the delivery. */
    case DriverAssigned = 'driver_assigned';
    /** Driver has picked up the order from the store. */
    case PickedUp = 'picked_up';
    /** Order delivered to the customer. */
    case Delivered = 'delivered';
    /** Customer has submitted a rating after delivery. */
    case Rated = 'rated';
    /** Cancelled by the customer. */
    case CancelledByUser = 'cancelled_by_user';
    /** Cancelled by the store. */
    case CancelledByStore = 'cancelled_by_store';
    /** Cancelled by the assigned driver. */
    case CancelledByDriver = 'cancelled_by_driver';
    /** Cancelled by an admin. */
    case CancelledByAdmin = 'cancelled_by_admin';
    /** System auto-cancelled (e.g. unpaid or unaccepted timeout). */
    case AutoCancelled = 'auto_cancelled';
    /** Delivery attempt failed; treated as a cancelled/terminal outcome. */
    case FailedDelivery = 'failed_delivery';
    /** Pharmacist rejected every prescription item on the order; terminal, distinct from a generic cancellation. */
    case RxRejected = 'rx_rejected';

    /**
     * All backed enum string values.
     *
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** Whether this status is a cancellation or failed-delivery outcome. */
    public function isCancelled(): bool
    {
        return in_array($this, [
            self::CancelledByUser,
            self::CancelledByStore,
            self::CancelledByDriver,
            self::CancelledByAdmin,
            self::AutoCancelled,
            self::FailedDelivery,
            self::RxRejected,
        ], true);
    }

    /** Whether the order can no longer progress (delivered, rated, or cancelled). */
    public function isTerminal(): bool
    {
        return in_array($this, [
            self::Delivered,
            self::Rated,
            self::CancelledByUser,
            self::CancelledByStore,
            self::CancelledByDriver,
            self::CancelledByAdmin,
            self::AutoCancelled,
            self::FailedDelivery,
            self::RxRejected,
        ], true);
    }

    /** Human-readable label for UI and notifications. */
    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'Awaiting payment',
            self::Placed => 'Placed',
            self::AwaitingRxVerification => 'Awaiting prescription verification',
            self::StoreAccepted => 'Accepted by store',
            self::Dispensing => 'Dispensing',
            self::ReadyForPickup => 'Ready for pickup',
            self::DriverAssigned => 'Driver assigned',
            self::PickedUp => 'Picked up',
            self::Delivered => 'Delivered',
            self::Rated => 'Rated',
            self::CancelledByUser => 'Cancelled by customer',
            self::CancelledByStore => 'Cancelled by store',
            self::CancelledByDriver => 'Cancelled by driver',
            self::CancelledByAdmin => 'Cancelled by admin',
            self::AutoCancelled => 'Auto-cancelled',
            self::FailedDelivery => 'Failed delivery',
            self::RxRejected => 'Prescription rejected',
        };
    }
}
