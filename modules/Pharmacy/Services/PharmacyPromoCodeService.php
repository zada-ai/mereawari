<?php

namespace Modules\Pharmacy\Services;

use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyPromoCode;
use Modules\Pharmacy\Models\PharmacyPromoCodeUsage;

/**
 * @group Pharmacy-Service-Promo-Code
 *
 * Validate, list, and redeem promo codes for API / user-web cart and checkout.
 */
class PharmacyPromoCodeService
{
    /**
     * Validate a promo code and calculate the discount amount.
     *
     * @param  array<int, array{product_id: int, category_id: int, line_total: float}>  $cartLines
     * @return array{promo_code_id: int, discount_amount: float, message: string}
     *
     * @throws ValidationException
     */
    public function validate(
        string $code,
        int $userId,
        ?int $storeId,
        float $subtotal,
        array $cartLines = []
    ): array {
        $promo = PharmacyPromoCode::active()
            ->where('code', strtoupper(trim($code)))
            ->first();

        if (! $promo) {
            throw ValidationException::withMessages([
                'promo_code' => 'Invalid or expired promo code.',
            ]);
        }

        $evaluation = $this->evaluateForCart($promo, $userId, $storeId, $subtotal, $cartLines);

        if (! $evaluation['eligible']) {
            throw ValidationException::withMessages([
                'promo_code' => $evaluation['ineligibility_reason'] ?? 'This promo code cannot be applied.',
            ]);
        }

        return [
            'promo_code_id' => $promo->id,
            'discount_amount' => (float) $evaluation['estimated_discount'],
            'message' => $this->successMessage(
                $promo,
                (float) $evaluation['estimated_discount'],
                (bool) $evaluation['has_scope'],
                $promo->discount_target ?? 'order'
            ),
        ];
    }

    /**
     * List active platform + store promos for the current cart, with eligibility.
     *
     * @param  array<int, array{product_id: int, category_id: int, line_total: float}>  $cartLines
     * @return list<array<string, mixed>>
     */
    public function listForCart(
        int $userId,
        ?int $storeId,
        float $subtotal,
        array $cartLines = []
    ): array {
        if ($storeId === null) {
            return [];
        }

        /** @var Collection<int, PharmacyPromoCode> $promos */
        $promos = PharmacyPromoCode::query()
            ->active()
            ->where(function ($q) use ($storeId) {
                $q->whereNull('store_id')->orWhere('store_id', $storeId);
            })
            ->with(['products:id', 'categories:id'])
            ->orderByDesc('id')
            ->get();

        return $promos->map(function (PharmacyPromoCode $promo) use ($userId, $storeId, $subtotal, $cartLines) {
            $evaluation = $this->evaluateForCart($promo, $userId, $storeId, $subtotal, $cartLines);

            return [
                'id' => $promo->id,
                'code' => $promo->code,
                'type' => $promo->type,
                'value' => (float) $promo->value,
                'min_order_value' => (float) $promo->min_order_value,
                'max_discount_amount' => $promo->max_discount_amount !== null
                    ? (float) $promo->max_discount_amount
                    : null,
                'discount_target' => $promo->discount_target ?? 'order',
                'store_id' => $promo->store_id,
                'starts_at' => $promo->starts_at?->toIso8601String(),
                'ends_at' => $promo->ends_at?->toIso8601String(),
                'description' => $this->description($promo),
                'eligible' => $evaluation['eligible'],
                'ineligibility_reason' => $evaluation['ineligibility_reason'],
                'estimated_discount' => $evaluation['estimated_discount'],
            ];
        })->values()->all();
    }

    /**
     * Evaluate a promo against the cart without throwing.
     *
     * @param  array<int, array{product_id: int, category_id: int, line_total: float}>  $cartLines
     * @return array{
     *     eligible: bool,
     *     ineligibility_reason: string|null,
     *     estimated_discount: float|null,
     *     has_scope: bool
     * }
     */
    public function evaluateForCart(
        PharmacyPromoCode $promo,
        int $userId,
        ?int $storeId,
        float $subtotal,
        array $cartLines = []
    ): array {
        if ($promo->store_id !== null && $promo->store_id !== $storeId) {
            return $this->ineligible('This promo code is not valid for this store.');
        }

        if ($subtotal < (float) $promo->min_order_value) {
            $shortfall = round((float) $promo->min_order_value - $subtotal, 2);

            return $this->ineligible('Add '.$shortfall.' more to use this promo.');
        }

        if ($promo->total_uses_limit !== null && $promo->totalUsesCount() >= $promo->total_uses_limit) {
            return $this->ineligible('This promo code has reached its usage limit.');
        }

        if ($promo->usesCountForUser($userId) >= $promo->per_user_limit) {
            return $this->ineligible('You have already used this promo code.');
        }

        $effectiveSubtotal = $subtotal;

        $linkedProductIds = $promo->relationLoaded('products')
            ? $promo->products->pluck('id')->all()
            : $promo->products()->pluck('pharmacy_products.id')->all();

        $linkedCategoryIds = $promo->relationLoaded('categories')
            ? $promo->categories->pluck('id')->all()
            : $promo->categories()->pluck('pharmacy_categories.id')->all();

        $hasScope = ! empty($linkedProductIds) || ! empty($linkedCategoryIds);

        if ($hasScope) {
            $matchedLines = array_filter($cartLines, function (array $line) use ($linkedProductIds, $linkedCategoryIds) {
                $productMatches = ! empty($linkedProductIds) && in_array((int) $line['product_id'], $linkedProductIds, true);
                $categoryMatches = ! empty($linkedCategoryIds) && in_array((int) $line['category_id'], $linkedCategoryIds, true);

                return $productMatches || $categoryMatches;
            });

            if (empty($matchedLines)) {
                return $this->ineligible('This promo code is not valid for the items in your cart.');
            }

            if ($promo->discount_target === 'items') {
                $effectiveSubtotal = round(array_sum(array_column($matchedLines, 'line_total')), 2);
            }
        }

        $discount = $this->calculateDiscount($promo, $effectiveSubtotal);

        return [
            'eligible' => true,
            'ineligibility_reason' => null,
            'estimated_discount' => $discount,
            'has_scope' => $hasScope,
        ];
    }

    /**
     * Record a promo code usage after a successful order placement.
     */
    public function redeem(int $promoCodeId, int $userId, string $orderId, float $discountApplied): void
    {
        PharmacyPromoCodeUsage::create([
            'promo_code_id' => $promoCodeId,
            'user_id' => $userId,
            'pharmacy_order_id' => $orderId,
            'discount_applied' => $discountApplied,
        ]);

        PharmacyOrder::where('id', $orderId)->update([
            'promo_id' => $promoCodeId,
            'discount' => $discountApplied,
            'discount_type' => 'promo',
        ]);
    }

    /**
     * Shape an ineligible evaluation result for list/validate callers.
     *
     * @return array{
     *     eligible: bool,
     *     ineligibility_reason: string,
     *     estimated_discount: null,
     *     has_scope: bool
     * }
     */
    private function ineligible(string $reason): array
    {
        return [
            'eligible' => false,
            'ineligibility_reason' => $reason,
            'estimated_discount' => null,
            'has_scope' => false,
        ];
    }

    /** Short human-readable promo summary for cart listing. */
    private function description(PharmacyPromoCode $promo): string
    {
        if ($promo->type === 'percentage') {
            $label = $promo->value.'% off';
            if ($promo->max_discount_amount !== null) {
                $label .= ' (up to '.$promo->max_discount_amount.')';
            }
        } else {
            $label = $promo->value.' off';
        }

        if ((float) $promo->min_order_value > 0) {
            $label .= ' · Min order '.$promo->min_order_value;
        }

        return $label;
    }

    /** Compute flat or percentage discount capped by max and subtotal. */
    private function calculateDiscount(PharmacyPromoCode $promo, float $effectiveSubtotal): float
    {
        if ($promo->type === 'percentage') {
            $discount = round($effectiveSubtotal * ($promo->value / 100), 2);

            if ($promo->max_discount_amount !== null) {
                $discount = min($discount, $promo->max_discount_amount);
            }

            return $discount;
        }

        return min(round($promo->value, 2), $effectiveSubtotal);
    }

    /** Success toast copy after a promo applies at checkout. */
    private function successMessage(
        PharmacyPromoCode $promo,
        float $discount,
        bool $hasScope,
        string $discountTarget
    ): string {
        if ($promo->type === 'percentage') {
            $label = $promo->value.'% off';
            if ($promo->max_discount_amount !== null) {
                $label .= ' (up to '.$promo->max_discount_amount.')';
            }
        } else {
            $label = $promo->value.' off';
        }

        if ($hasScope && $discountTarget === 'items') {
            $label .= ' on selected items';
        }

        return 'Promo applied — '.$label.'. You save '.$discount.'!';
    }
}
