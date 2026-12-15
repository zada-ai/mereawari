<?php

namespace App\Services;

/**
 * @group Service-Unified-Order-Stage
 *
 * The one place that says whether an order is still going on, finished, or cancelled: for food, grocery, pharmacy and
 * parcel orders from their status, for marketplace orders from their seller shares, for rides from their flags. The
 * Orders page filters, counts and pins "Active" orders from this, so a status added to a module that is missing here
 * is caught by a test that walks every status of every module.
 *
 * Anything a list does not name counts as ACTIVE, so a new status never makes an order disappear; the test makes sure
 * none is left unnamed.
 */
final class UnifiedOrderStage
{
    public const ACTIVE = 'active';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const STAGES = [self::ACTIVE, self::COMPLETED, self::CANCELLED];

    /** Verticals whose stage comes straight from one `status` column. */
    private const BY_STATUS = [
        'food' => [
            self::COMPLETED => ['delivered', 'rated'],
            self::CANCELLED => ['cancelled_by_user', 'cancelled_by_store', 'cancelled_by_driver', 'cancelled_by_admin', 'auto_cancelled', 'failed_delivery'],
        ],
        'grocery' => [
            self::COMPLETED => ['delivered', 'rated'],
            self::CANCELLED => ['cancelled_by_user', 'cancelled_by_store', 'cancelled_by_driver', 'cancelled_by_admin', 'auto_cancelled', 'failed_delivery'],
        ],
        'pharmacy' => [
            self::COMPLETED => ['delivered', 'rated'],
            self::CANCELLED => ['cancelled_by_user', 'cancelled_by_store', 'cancelled_by_driver', 'cancelled_by_admin', 'auto_cancelled', 'failed_delivery', 'rx_rejected'],
        ],
        'courier' => [
            self::COMPLETED => ['completed'],
            self::CANCELLED => ['cancelled', 'failed', 'expired'],
        ],
    ];

    /** Seller-share statuses that mean the customer is not getting those goods. */
    public const MARKETPLACE_DEAD = ['seller_rejected', 'cancelled', 'expired', 'delivery_failed', 'returning_to_seller', 'returned_to_seller'];

    /** @return list<string> the status values of a vertical in a stage (completed or cancelled only) */
    public static function statuses(string $vertical, string $stage): array
    {
        return self::BY_STATUS[$vertical][$stage] ?? [];
    }

    /** @return list<string> every status a status-column vertical names (for the coverage test) */
    public static function named(string $vertical): array
    {
        return array_merge(...array_values(self::BY_STATUS[$vertical] ?? [[]]));
    }

    /** True for the verticals whose stage is decided by one status column. */
    public static function usesStatusColumn(string $vertical): bool
    {
        return isset(self::BY_STATUS[$vertical]);
    }

    public static function forStatus(string $vertical, ?string $status): string
    {
        $status = strtolower((string) $status);
        if (in_array($status, self::statuses($vertical, self::COMPLETED), true)) {
            return self::COMPLETED;
        }
        if (in_array($status, self::statuses($vertical, self::CANCELLED), true)) {
            return self::CANCELLED;
        }

        return self::ACTIVE;
    }

    /** The marketplace's whole-order summary status (`EcommerceOrderPresenter::summary`) as a stage. */
    public static function forMarketplace(string $summaryStatus): string
    {
        return match ($summaryStatus) {
            'delivered' => self::COMPLETED,
            'cancelled' => self::CANCELLED,
            default => self::ACTIVE,
        };
    }

    /**
     * A ride is cancelled or completed by its flags; otherwise it is active (scheduled, searching or on the road).
     */
    public static function forRide(bool $completed, bool $cancelled): string
    {
        return match (true) {
            $cancelled => self::CANCELLED,
            $completed => self::COMPLETED,
            default => self::ACTIVE,
        };
    }
}
