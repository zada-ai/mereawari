<?php

namespace Modules\Ecommerce\Enums;

/**
 * Lifecycle of one seller's share of an order.
 *
 *   pending_payment (online only) -> placed -> seller_confirmed -> packed
 *   packed -> awaiting_courier -> courier_assigned -> out_for_delivery -> delivered
 *   delivery failed:  out_for_delivery -> delivery_failed -> returning_to_seller -> returned_to_seller
 *   no courier:       awaiting_courier -> courier_unavailable (re-offered by an admin, or cancelled by the customer)
 *   ended without delivery before packing: seller_rejected | cancelled | expired
 */
enum EcommerceSubOrderStatus: string
{
    /** Online order whose gateway payment has not settled yet: stock is held, the seller is not told. */
    case PendingPayment = 'pending_payment';
    case Placed = 'placed';
    case SellerConfirmed = 'seller_confirmed';
    case Packed = 'packed';
    case SellerRejected = 'seller_rejected';
    case Cancelled = 'cancelled';
    case Expired = 'expired';
    /** The courier job exists and is being offered to drivers. */
    case AwaitingCourier = 'awaiting_courier';
    case CourierAssigned = 'courier_assigned';
    case OutForDelivery = 'out_for_delivery';
    case Delivered = 'delivered';
    case DeliveryFailed = 'delivery_failed';
    case ReturningToSeller = 'returning_to_seller';
    case ReturnedToSeller = 'returned_to_seller';
    /** Nobody took the job in time (or the pickup failed): needs an admin, or the customer may cancel free. */
    case CourierUnavailable = 'courier_unavailable';

    public function label(): string
    {
        return match ($this) {
            self::PendingPayment => 'Awaiting payment',
            self::Placed => 'Placed',
            self::SellerConfirmed => 'Confirmed',
            self::Packed => 'Packed',
            self::SellerRejected => 'Rejected by seller',
            self::Cancelled => 'Cancelled',
            self::Expired => 'Not confirmed in time',
            self::AwaitingCourier => 'Waiting for a courier',
            self::CourierAssigned => 'Courier assigned',
            self::OutForDelivery => 'Out for delivery',
            self::Delivered => 'Delivered',
            self::DeliveryFailed => 'Delivery failed',
            self::ReturningToSeller => 'Returning to seller',
            self::ReturnedToSeller => 'Returned to seller',
            self::CourierUnavailable => 'No courier available',
        };
    }

    /** Ended without fulfilment before the goods left: stock is released and money returned. */
    public function isFailed(): bool
    {
        return in_array($this, [self::SellerRejected, self::Cancelled, self::Expired], true);
    }

    /** The goods were handed to delivery and did not reach the customer. */
    public function isDeliveryFailure(): bool
    {
        return in_array($this, [self::DeliveryFailed, self::ReturningToSeller, self::ReturnedToSeller], true);
    }

    /** Not a live share any more: the customer is not getting these goods. */
    public function isDead(): bool
    {
        return $this->isFailed() || $this->isDeliveryFailure();
    }

    /** Packed and with (or waiting for) the courier, not yet delivered. */
    public function isWithCourier(): bool
    {
        return in_array($this, [self::Packed, self::AwaitingCourier, self::CourierAssigned, self::OutForDelivery, self::CourierUnavailable], true);
    }

    /** Statuses a customer may still cancel from. */
    public function customerCanCancel(): bool
    {
        return in_array($this, [self::PendingPayment, self::Placed, self::SellerConfirmed, self::CourierUnavailable], true);
    }

    /** True once the goods have left the shelf (stock was consumed, not just reserved). */
    public function stockConsumed(): bool
    {
        return in_array($this, [self::Packed, self::AwaitingCourier, self::CourierAssigned, self::OutForDelivery, self::CourierUnavailable, self::Delivered, self::DeliveryFailed, self::ReturningToSeller, self::ReturnedToSeller], true);
    }
}
