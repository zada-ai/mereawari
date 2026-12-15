<?php

namespace Modules\Ecommerce\Enums;

/**
 * Lifecycle of a customer return of some lines of a delivered share.
 *
 *   requested -> approved -> pickup_scheduled -> picked_up -> received -> refunded
 *   requested -> rejected -> (appeal) disputed -> admin approves (back to approved / refunded) or admin_rejected
 *   received -> disputed (the seller reports a problem) -> admin decides
 *   ends without a refund: cancelled (customer withdrew), lapsed (customer unavailable at pickup), admin_rejected
 */
enum EcommerceReturnStatus: string
{
    case Requested = 'requested';
    case Approved = 'approved';
    case PickupScheduled = 'pickup_scheduled';
    case PickedUp = 'picked_up';
    case Received = 'received';
    case Refunded = 'refunded';
    case Rejected = 'rejected';
    case Disputed = 'disputed';
    case AdminRejected = 'admin_rejected';
    case Cancelled = 'cancelled';
    case Lapsed = 'lapsed';

    public function label(): string
    {
        return match ($this) {
            self::Requested => 'Waiting for the seller',
            self::Approved => 'Approved, arranging pickup',
            self::PickupScheduled => 'Pickup scheduled',
            self::PickedUp => 'On its way back to the seller',
            self::Received => 'Received by the seller',
            self::Refunded => 'Refunded',
            self::Rejected => 'Rejected by the seller',
            self::Disputed => 'With support',
            self::AdminRejected => 'Rejected by support',
            self::Cancelled => 'Cancelled',
            self::Lapsed => 'Pickup missed',
        };
    }

    /** Still going: it freezes the share's payout and blocks another return on the same share. */
    public function isOpen(): bool
    {
        return in_array($this, [self::Requested, self::Approved, self::PickupScheduled, self::PickedUp, self::Received, self::Disputed], true);
    }

    /** Goods the customer can still lose a claim on: counts against the quantity that may be returned. */
    public function claimsQuantity(): bool
    {
        return $this->isOpen() || $this === self::Refunded;
    }

    /** The customer may still withdraw: the parcel has not left their hands. */
    public function customerCanCancel(): bool
    {
        return in_array($this, [self::Requested, self::Approved, self::PickupScheduled], true);
    }
}
