<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Enums\EcommerceReturnStatus as ReturnStatus;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;

/**
 * @group Ecommerce-Service-CustomerRisk
 *
 * Two light guards against abuse, both driven by settings and both switchable off:
 *   - return rate: returns asked for in the last N days against deliveries in the same period; above the threshold (with
 *     enough deliveries to mean something) a change-of-mind return goes to support instead of waiting for the seller;
 *   - cash on delivery: a new customer may pay cash only up to a limit, and a customer who failed deliveries by their own
 *     doing recently cannot pay cash for a while.
 */
class EcommerceCustomerRiskService
{
    public static function setting(string $name, float|int $default): float
    {
        $v = get_settings($name);

        return ($v === null || $v === '') ? (float) $default : (float) $v;
    }

    /** @return array{deliveries: int, returns: int, rate: float, flagged: bool, days: int} rate is a percentage */
    public function returnRisk(int $userId): array
    {
        $days = max((int) self::setting('ecommerce_return_abuse_days', 90), 1);
        $since = now()->subDays($days);

        $deliveries = (int) DB::table('ecommerce_sub_orders as s')->join('ecommerce_orders as o', 'o.id', '=', 's.ecommerce_order_id')
            ->where('o.user_id', $userId)->where('s.status', Status::Delivered->value)->where('s.delivered_at', '>=', $since)->count();

        // Withdrawn, missed and refused returns do not count against the customer.
        $counted = array_map(fn (ReturnStatus $s) => $s->value, [
            ReturnStatus::Requested, ReturnStatus::Approved, ReturnStatus::PickupScheduled, ReturnStatus::PickedUp,
            ReturnStatus::Received, ReturnStatus::Refunded, ReturnStatus::Disputed,
        ]);
        $returns = (int) DB::table('ecommerce_return_requests')->where('user_id', $userId)->where('created_at', '>=', $since)->whereIn('status', $counted)->count();

        $rate = $deliveries > 0 ? round($returns * 100 / $deliveries, 1) : ($returns > 0 ? 100.0 : 0.0);
        $enabled = self::setting('ecommerce_return_abuse_enabled', 1) === 1.0;
        $flagged = $enabled
            && $deliveries >= (int) self::setting('ecommerce_return_abuse_min_deliveries', 5)
            && $rate > self::setting('ecommerce_return_abuse_threshold_percent', 40);

        return ['deliveries' => $deliveries, 'returns' => $returns, 'rate' => $rate, 'flagged' => $flagged, 'days' => $days];
    }

    public function openReturns(int $userId): int
    {
        $open = array_map(fn (ReturnStatus $s) => $s->value, array_filter(ReturnStatus::cases(), fn ($s) => $s->isOpen()));

        return (int) DB::table('ecommerce_return_requests')->where('user_id', $userId)->whereIn('status', $open)->count();
    }

    /**
     * May this customer pay cash for an order of [$grandTotal]?
     *
     * @return array{available: bool, code: ?string, reason: ?string}
     */
    public function cod(User $user, float $grandTotal): array
    {
        if (self::setting('ecommerce_cod_limits_enabled', 1) !== 1.0) {
            return ['available' => true, 'code' => null, 'reason' => null];
        }

        $failures = (int) DB::table('ecommerce_sub_orders as s')->join('ecommerce_orders as o', 'o.id', '=', 's.ecommerce_order_id')
            ->where('o.user_id', $user->id)->where('s.delivery_fault', 'customer')
            ->where('s.delivery_failed_at', '>=', now()->subDays(max((int) self::setting('ecommerce_cod_block_days', 30), 1)))->count();
        if ($failures >= (int) self::setting('ecommerce_cod_block_failures', 2)) {
            return ['available' => false, 'code' => 'cod_blocked', 'reason' => 'Cash on delivery is paused after missed deliveries. Pay from your wallet or online.'];
        }

        $delivered = (int) DB::table('ecommerce_sub_orders as s')->join('ecommerce_orders as o', 'o.id', '=', 's.ecommerce_order_id')
            ->where('o.user_id', $user->id)->where('s.status', Status::Delivered->value)->count();
        $limit = self::setting('ecommerce_cod_new_customer_limit', 2000);
        if ($delivered < (int) self::setting('ecommerce_cod_new_customer_orders', 3) && $limit > 0 && $grandTotal > $limit) {
            return ['available' => false, 'code' => 'cod_limit', 'reason' => 'Cash on delivery is available up to '.number_format($limit, 2).' until you have received a few orders. Pay from your wallet or online.'];
        }

        return ['available' => true, 'code' => null, 'reason' => null];
    }
}
