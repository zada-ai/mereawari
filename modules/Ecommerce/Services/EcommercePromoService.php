<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommercePromoCode;
use Modules\Ecommerce\Models\EcommercePromoCodeUsage;

/**
 * @group Ecommerce-Service-Promo
 *
 * Promo codes like the Food and Grocery modules': a percentage or flat discount, a minimum order, a cap, total and
 * per-customer limits, a schedule, and a scope (every seller or one seller; the whole basket or only chosen products /
 * categories). The customer types the code; nothing applies by itself.
 *
 * Money (as in Food): the SELLER bears the discount. Commission stays on the full price, so seller_net = items +
 * handling - commission - discount. A seller's code works on that seller's items only; a marketplace-wide code is worked
 * out on the whole basket once, then split over the lines it covers in proportion to their value, so each seller's share
 * carries exactly its part. A line's discount never goes above what the seller keeps after commission, so a seller is
 * never charged more than the goods earn. Tax stays on the full price.
 *
 * Used by the checkout quote (which never throws on a bad code: the customer sees why, and the basket still prices)
 * and by placement (which refuses a code that no longer works). A use is recorded when the order is placed and given
 * back if every part of that order ends without delivery, so a failed order does not burn a one-per-customer code.
 */
class EcommercePromoService
{
    /**
     * Work out the discount of [$promo] on a priced basket.
     *
     * @param  list<array{store_id: int, lines: list<array{key: string, product_id: int, category_id: ?int, line_total: float, commission_percent: float}>}>  $groups
     * @return array{eligible: bool, reason: ?string, discount: float, lines: array<string, float>, by_store: array<int, float>}
     */
    public function evaluate(EcommercePromoCode $promo, int $userId, array $groups): array
    {
        $scoped = $promo->ecommerce_store_id !== null;
        $inScope = array_values(array_filter($groups, fn ($g) => ! $scoped || (int) $g['store_id'] === (int) $promo->ecommerce_store_id));
        if ($inScope === []) {
            return $this->no('This code is not valid for the sellers in your cart.');
        }

        $lines = [];
        foreach ($inScope as $g) {
            foreach ($g['lines'] as $line) {
                $lines[] = $line + ['store_id' => (int) $g['store_id']];
            }
        }
        $subtotal = round(array_sum(array_column($lines, 'line_total')), 2);

        if ($subtotal < (float) $promo->min_order_value) {
            return $this->no('Add '.number_format((float) $promo->min_order_value - $subtotal, 2, '.', '').' more to use this code.');
        }
        if ($promo->total_uses_limit !== null && $promo->totalUsesCount() >= $promo->total_uses_limit) {
            return $this->no('This code has reached its usage limit.');
        }
        if ($promo->usesCountForUser($userId) >= $promo->per_user_limit) {
            return $this->no('You have already used this code.');
        }

        $productIds = $promo->products()->pluck('ecommerce_products.id')->map(fn ($i) => (int) $i)->all();
        $categoryIds = $this->withDescendants($promo->categories()->pluck('ecommerce_categories.id')->map(fn ($i) => (int) $i)->all());
        $hasScope = $productIds !== [] || $categoryIds !== [];

        $matched = $lines;
        if ($hasScope) {
            $matched = array_values(array_filter($lines, fn ($l) => in_array((int) $l['product_id'], $productIds, true)
                || ($l['category_id'] !== null && in_array((int) $l['category_id'], $categoryIds, true))));
            if ($matched === []) {
                return $this->no('This code is not valid for the items in your cart.');
            }
        }

        // "Whole basket" discounts every line in scope; "items only" just the matching ones.
        $base = $promo->discount_target === 'items' ? $matched : $lines;
        $baseTotal = round(array_sum(array_column($base, 'line_total')), 2);
        if ($baseTotal <= 0) {
            return $this->no('This code does not apply to anything in your cart.');
        }

        $discount = $promo->type === 'percentage'
            ? round($baseTotal * (float) $promo->value / 100, 2)
            : min(round((float) $promo->value, 2), $baseTotal);
        if ($promo->max_discount_amount !== null) {
            $discount = min($discount, (float) $promo->max_discount_amount);
        }
        $discount = min(max($discount, 0.0), $baseTotal);

        [$perLine, $byStore] = $this->allocate($discount, $base);
        $given = round(array_sum($perLine), 2);
        if ($given <= 0) {
            return $this->no('This code gives no discount on your cart.');
        }

        return ['eligible' => true, 'reason' => null, 'discount' => $given, 'lines' => $perLine, 'by_store' => $byStore];
    }

    /**
     * Split a discount over lines in proportion to their value (the last takes the rounding), never more on a line than
     * the seller keeps of it after commission.
     *
     * @param  list<array<string, mixed>>  $base
     * @return array{0: array<string, float>, 1: array<int, float>}
     */
    private function allocate(float $discount, array $base): array
    {
        $total = array_sum(array_column($base, 'line_total'));
        $left = $discount;
        $perLine = [];
        $byStore = [];
        $last = array_key_last($base);

        foreach ($base as $i => $line) {
            $part = $i === $last ? $left : round($discount * $line['line_total'] / $total, 2);
            $keeps = round($line['line_total'] * (1 - (float) $line['commission_percent'] / 100), 2);
            $part = max(0.0, min($part, $left, $keeps));
            $left = round($left - $part, 2);
            $perLine[$line['key']] = $part;
            $byStore[$line['store_id']] = round(($byStore[$line['store_id']] ?? 0) + $part, 2);
        }

        return [$perLine, $byStore];
    }

    /**
     * Look the code up and evaluate it; never throws.
     *
     * @return array{promo: ?EcommercePromoCode, result: ?array<string, mixed>, error: ?string}
     */
    public function resolve(?string $code, int $userId, array $groups): array
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return ['promo' => null, 'result' => null, 'error' => null];
        }
        $promo = EcommercePromoCode::query()->active()->where('code', $code)->first();
        if (! $promo) {
            return ['promo' => null, 'result' => null, 'error' => 'Invalid or expired code.'];
        }
        $result = $this->evaluate($promo, $userId, $groups);

        return ['promo' => $promo, 'result' => $result['eligible'] ? $result : null, 'error' => $result['eligible'] ? null : $result['reason']];
    }

    /**
     * The codes that could be used with this basket, each with whether it works now and why not.
     *
     * @return list<array<string, mixed>>
     */
    public function listForCart(int $userId, array $groups): array
    {
        $storeIds = array_map(fn ($g) => (int) $g['store_id'], $groups);
        if ($storeIds === []) {
            return [];
        }

        return EcommercePromoCode::query()->active()
            ->where(fn ($q) => $q->whereNull('ecommerce_store_id')->orWhereIn('ecommerce_store_id', $storeIds))
            ->orderByDesc('id')->get()
            ->map(function (EcommercePromoCode $p) use ($userId, $groups) {
                $r = $this->evaluate($p, $userId, $groups);

                return [
                    'code' => $p->code,
                    'title' => $p->title,
                    'description' => $this->describe($p),
                    'seller_id' => $p->ecommerce_store_id,
                    'eligible' => $r['eligible'],
                    'reason' => $r['reason'],
                    'estimated_discount' => $r['eligible'] ? $r['discount'] : null,
                    'ends_at' => $p->ends_at?->toIso8601String(),
                ];
            })->values()->all();
    }

    /**
     * Seller id => the offer line to show on their page (the newest active, visible code of their own).
     *
     * @param  list<int>  $storeIds
     * @return array<int, array{code: string, text: string}>
     */
    public function offersFor(array $storeIds): array
    {
        if ($storeIds === []) {
            return [];
        }
        $out = [];
        foreach (EcommercePromoCode::query()->active()->where('show_as_offer', true)->whereIn('ecommerce_store_id', $storeIds)->orderBy('id')->get() as $p) {
            $out[(int) $p->ecommerce_store_id] = ['code' => $p->code, 'text' => $p->title ?: $this->describe($p)];
        }

        return $out;
    }

    /**
     * Record that [$order] used [$promo]. Called inside the placement transaction: the promo row is locked so two
     * customers racing for the last use cannot both get it.
     *
     * @throws ValidationException
     */
    public function redeem(EcommercePromoCode $promo, EcommerceOrder $order, float $discount): void
    {
        $locked = EcommercePromoCode::query()->whereKey($promo->id)->lockForUpdate()->firstOrFail();
        if (! EcommercePromoCode::query()->active()->whereKey($promo->id)->exists()) {
            throw ValidationException::withMessages(['promo_code' => 'Invalid or expired code.']);
        }
        if ($locked->total_uses_limit !== null && $locked->totalUsesCount() >= $locked->total_uses_limit) {
            throw ValidationException::withMessages(['promo_code' => 'This code has reached its usage limit.']);
        }
        if ($locked->usesCountForUser((int) $order->user_id) >= $locked->per_user_limit) {
            throw ValidationException::withMessages(['promo_code' => 'You have already used this code.']);
        }

        EcommercePromoCodeUsage::query()->create([
            'ecommerce_promo_code_id' => $promo->id, 'user_id' => $order->user_id, 'ecommerce_order_id' => $order->id, 'discount_applied' => $discount,
        ]);
    }

    /** Give the use back when nothing of the order will be delivered (cancelled, rejected, expired). Safe to call often. */
    public function releaseIfDead(string $orderId): void
    {
        if (! EcommercePromoCodeUsage::query()->where('ecommerce_order_id', $orderId)->exists()) {
            return;
        }
        $alive = DB::table('ecommerce_sub_orders')->where('ecommerce_order_id', $orderId)
            ->whereNotIn('status', ['seller_rejected', 'cancelled', 'expired'])->exists();
        if (! $alive) {
            EcommercePromoCodeUsage::query()->where('ecommerce_order_id', $orderId)->delete();
        }
    }

    public function describe(EcommercePromoCode $p): string
    {
        $label = $p->type === 'percentage' ? rtrim(rtrim(number_format((float) $p->value, 2, '.', ''), '0'), '.').'% off' : number_format((float) $p->value, 2, '.', '').' off';
        if ($p->type === 'percentage' && $p->max_discount_amount !== null) {
            $label .= ' (up to '.number_format((float) $p->max_discount_amount, 2, '.', '').')';
        }
        if ((float) $p->min_order_value > 0) {
            $label .= ' · min order '.number_format((float) $p->min_order_value, 2, '.', '');
        }

        return $label;
    }

    /** @param list<int> $ids */
    private function withDescendants(array $ids): array
    {
        $all = $ids;
        $frontier = $ids;
        while ($frontier !== []) {
            $frontier = EcommerceCategory::query()->whereIn('parent_id', $frontier)->pluck('id')->map(fn ($i) => (int) $i)->diff($all)->values()->all();
            $all = array_merge($all, $frontier);
        }

        return $all;
    }

    private function no(string $reason): array
    {
        return ['eligible' => false, 'reason' => $reason, 'discount' => 0.0, 'lines' => [], 'by_store' => []];
    }
}
