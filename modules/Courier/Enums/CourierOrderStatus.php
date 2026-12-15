<?php

namespace Modules\Courier\Enums;

/**
 * @group Courier-Enum-Order-Status
 *
 * Lifecycle of a courier job header.
 */
enum CourierOrderStatus: string
{
    /** An online payment has been asked for and not yet confirmed: not offered to drivers until it is. */
    case PendingPayment = 'pending_payment';
    case Placed = 'placed';
    case Pooled = 'pooled';
    case Assigned = 'assigned';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';
    case Failed = 'failed';
    case Expired = 'expired';

    public function isTerminal(): bool
    {
        return in_array($this, [self::Completed, self::Cancelled, self::Failed, self::Expired], true);
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
