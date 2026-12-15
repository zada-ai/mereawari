<?php

namespace Modules\Courier\Services;

use Illuminate\Support\Facades\DB;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPromoCode;
use Modules\Courier\Models\CourierPromoCodeUsage;

/**
 * @group Courier-Service-Promo
 *
 * Promo codes on the delivery fare. A discount comes off the fare before tax, never above the fare.
 * The platform funds it (see CourierQuoteService::price and CourierEarningsService::settle).
 *
 * Stable error codes: promo_invalid, promo_expired, promo_used_up, promo_min_not_met, promo_not_eligible.
 */
class CourierPromoService
{
    /** Orders that never took a customer's money for the job, so they do not count as having used the service. */
    private const NOT_A_REAL_ORDER = ['cancelled', 'failed', 'expired'];

    public static function normalise(string $code): string
    {
        return strtoupper(trim($code));
    }

    /**
     * Check a code against a job and work out its discount. Read-only; used for quotes.
     *
     * @return array{promo: CourierPromoCode, discount: float}
     *
     * @throws CourierException
     */
    public function evaluate(string $code, ?int $userId, float $subtotal, ?string $zoneId, string $serviceLevel): array
    {
        $promo = CourierPromoCode::query()->where('code', self::normalise($code))->where('active', true)->first();
        if (! $promo || ($promo->starts_at && $promo->starts_at->isFuture())) {
            throw new CourierException('promo_invalid', 'That promo code is not valid.');
        }
        if ($promo->ends_at && $promo->ends_at->isPast()) {
            throw new CourierException('promo_expired', 'That promo code has expired.');
        }
        if (! $userId) {
            throw new CourierException('promo_not_eligible', 'Promo codes need a customer account.');
        }
        if ($promo->zone_id && $promo->zone_id !== $zoneId) {
            throw new CourierException('promo_not_eligible', 'That promo code is not available in your area.');
        }
        if ($promo->service_level && $promo->service_level !== $serviceLevel) {
            throw new CourierException('promo_not_eligible', 'That promo code does not apply to this delivery speed.');
        }
        if ($subtotal < (float) $promo->min_fare) {
            throw new CourierException('promo_min_not_met', 'This delivery is below the minimum for that promo code.');
        }
        $this->assertLimits($promo, $userId);
        if ($promo->first_order_only && $this->hasOrderedBefore($userId)) {
            throw new CourierException('promo_not_eligible', 'That promo code is for first orders only.');
        }

        return ['promo' => $promo, 'discount' => $this->discountFor($promo, $subtotal)];
    }

    public function discountFor(CourierPromoCode $promo, float $subtotal): float
    {
        $discount = $promo->type === 'percent' ? $subtotal * (float) $promo->value / 100 : (float) $promo->value;
        if ($promo->max_discount !== null && (float) $promo->max_discount > 0) {
            $discount = min($discount, (float) $promo->max_discount);
        }

        return round(max(min($discount, $subtotal), 0), 2);
    }

    /**
     * Record the redemption for a new order. Call inside the order-creation transaction: the code's row is
     * locked while the limits are re-checked, so two simultaneous orders cannot overspend a limit.
     *
     * @throws CourierException
     */
    public function redeem(CourierOrder $order, int $promoCodeId, float $discount): void
    {
        $promo = CourierPromoCode::query()->whereKey($promoCodeId)->lockForUpdate()->first();
        if (! $promo || ! $promo->active || ($promo->ends_at && $promo->ends_at->isPast())) {
            throw new CourierException('promo_expired', 'That promo code is no longer available.');
        }
        $this->assertLimits($promo, (int) $order->user_id);

        CourierPromoCodeUsage::query()->create([
            'promo_code_id' => $promo->id,
            'user_id' => $order->user_id,
            'courier_order_id' => $order->id,
            'discount_applied' => $discount,
        ]);
    }

    /**
     * Give the code back when the job ended without the customer paying for it (cancelled, expired or
     * failed, refunded in full). A job that kept a cancellation fee keeps its redemption.
     */
    public function release(CourierOrder $order): bool
    {
        if (! $order->promo_code_id || (float) $order->cancellation_fee > 0) {
            return false;
        }

        return CourierPromoCodeUsage::query()
            ->where('courier_order_id', $order->id)
            ->whereNull('released_at')
            ->update(['released_at' => now()]) > 0;
    }

    /** @throws CourierException */
    private function assertLimits(CourierPromoCode $promo, int $userId): void
    {
        if ($promo->total_uses_limit !== null && $promo->activeUsages()->count() >= $promo->total_uses_limit) {
            throw new CourierException('promo_used_up', 'That promo code has been fully used.');
        }
        if ($promo->per_user_limit !== null && $promo->activeUsages()->where('user_id', $userId)->count() >= $promo->per_user_limit) {
            throw new CourierException('promo_used_up', 'You have already used that promo code.');
        }
    }

    private function hasOrderedBefore(int $userId): bool
    {
        return CourierOrder::query()->where('user_id', $userId)->whereNotIn('status', self::NOT_A_REAL_ORDER)->exists();
    }
}
