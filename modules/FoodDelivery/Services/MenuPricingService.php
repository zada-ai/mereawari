<?php

namespace Modules\FoodDelivery\Services;

use Illuminate\Validation\ValidationException;
use App\Support\Geo\DeliveryFeeCalculator;
use Modules\FoodDelivery\Enums\FoodOrderType;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuItem;
use Modules\FoodDelivery\Models\MenuItemAddon;
use Modules\FoodDelivery\Models\MenuItemVariantGroup;
use Modules\FoodDelivery\Models\MenuItemVariantOption;

/**
 * Menu item variant/addon validation, unit pricing, order totals, and variation label helpers.
 */
class MenuPricingService
{
    /**
     * Normalize and validate variant/addon selections for a menu item.
     *
     * @param  array{
     *   variant_option_ids?: array<int>,
     *   addons?: array<int, array{id: int, qty?: int}>
     * }  $payload
     * @return array{variant_option_ids: array<int>, addons: array<int, array{id: int, qty: int}>}
     */
    public function buildVariations(MenuItem $menuItem, array $payload): array
    {
        $variantOptionIds = $menuItem->has_variants
            ? array_values(array_unique(array_map('intval', $payload['variant_option_ids'] ?? [])))
            : [];
        $addons = collect($payload['addons'] ?? [])
            ->map(fn ($addon) => [
                'id' => (int) ($addon['id'] ?? 0),
                'qty' => max(1, (int) ($addon['qty'] ?? 1)),
            ])
            ->filter(fn ($addon) => $addon['id'] > 0)
            ->values()
            ->all();

        if ($menuItem->has_variants) {
            $this->validateVariantSelections($menuItem, $variantOptionIds);
        }
        $this->validateAddonSelections($menuItem, $addons);

        return [
            'variant_option_ids' => $variantOptionIds,
            'addons' => $addons,
        ];
    }

    /**
     * Unit price for one item including variant extras, addon qty, and item discount.
     *
     * @param  array{variant_option_ids?: array<int>, addons?: array<int, array{id: int, qty: int}>}  $variations
     */
    public function calculateUnitPrice(MenuItem $menuItem, array $variations): float
    {
        // Variant option prices are extras on top of base_price (0 = same as base).
        $price = (float) $menuItem->base_price;

        if ($menuItem->has_variants) {
            $optionIds = $variations['variant_option_ids'] ?? [];
            $options = MenuItemVariantOption::query()
                ->whereIn('id', $optionIds)
                ->where('active', true)
                ->get();

            $price += (float) $options->sum('price');
        }

        foreach ($variations['addons'] ?? [] as $addonSelection) {
            $addon = $menuItem->addons->firstWhere('id', $addonSelection['id']);
            if ($addon) {
                $price += (float) $addon->price * (int) ($addonSelection['qty'] ?? 1);
            }
        }

        return round($this->applyItemDiscount($price, $menuItem), 2);
    }

    /**
     * Order-level totals from priced lines (subtotal, fees, tax, convenience, total).
     *
     * @param  array<int, array{
     *   menu_item: MenuItem,
     *   quantity: int,
     *   variations: array{variant_option_ids: array<int>, addons: array<int, array{id: int, qty: int}>},
     *   unit_price: float,
     *   line_total: float
     * }>  $lines
     * @return array{
     *   subtotal: float,
     *   delivery_fee: float,
     *   service_tax: float,
     *   convenience_fee: float,
     *   discount: float,
     *   total: float,
     *   store_price: float
     * }
     */
    public function calculateOrderTotals(FoodStore $store, array $lines, FoodOrderType $orderType, ?array $deliveryLocation = null): array
    {
        $subtotal = round(collect($lines)->sum('line_total'), 2);
        $deliveryFee = $orderType->chargesDeliveryFee()
            ? $this->resolveDeliveryFee($store, $deliveryLocation)
            : 0.0;

        $serviceTaxPercent = (float) (get_settings('service_tax_for_food') ?: 0);
        $serviceTax = round($subtotal * ($serviceTaxPercent / 100), 2);

        $convenienceFeeSetting = (float) (get_settings('food_convenience_fee') ?: 0);
        $convenienceFeeType = (int) (get_settings('food_convenience_fee_type') ?: 0);
        $convenienceFee = $convenienceFeeType === 1
            ? round($subtotal * ($convenienceFeeSetting / 100), 2)
            : round($convenienceFeeSetting, 2);

        $discount = 0.0;
        $total = round($subtotal + $deliveryFee + $serviceTax + $convenienceFee - $discount, 2);

        return [
            'subtotal' => $subtotal,
            'delivery_fee' => $deliveryFee,
            'service_tax' => $serviceTax,
            'convenience_fee' => $convenienceFee,
            'discount' => $discount,
            'total' => $total,
            'store_price' => $subtotal,
        ];
    }

    /**
     * Human-readable variant labels (e.g. "Size: Large") for cart/order display.
     *
     * @param  array{variant_option_ids?: array<int>, addons?: array<int, array{id: int, qty: int}>}  $variations
     * @return array<int, string>
     */
    public function variantLabels(MenuItem $menuItem, array $variations): array
    {
        $labels = [];
        $optionIds = $variations['variant_option_ids'] ?? [];

        foreach ($menuItem->variantGroups as $group) {
            $option = $group->options->firstWhere(fn ($opt) => in_array((int) $opt->id, $optionIds, true));
            if ($option) {
                $labels[] = "{$group->name}: {$option->name}";
            }
        }

        return $labels;
    }

    /**
     * Human-readable addon labels (with qty when > 1) for cart/order display.
     *
     * @param  array{variant_option_ids?: array<int>, addons?: array<int, array{id: int, qty: int}>}  $variations
     * @return array<int, string>
     */
    public function addonLabels(MenuItem $menuItem, array $variations): array
    {
        $labels = [];

        foreach ($variations['addons'] ?? [] as $addonSelection) {
            $addon = $menuItem->addons->firstWhere('id', $addonSelection['id']);
            if ($addon) {
                $qty = (int) ($addonSelection['qty'] ?? 1);
                $labels[] = $qty > 1 ? "{$addon->name} x{$qty}" : $addon->name;
            }
        }

        return $labels;
    }

    /**
     * Whether two variation payloads are equivalent after normalization (for cart merge).
     *
     * @param  array{variant_option_ids?: array<int>, addons?: array<int, array{id: int, qty?: int}>}  $left
     * @param  array{variant_option_ids?: array<int>, addons?: array<int, array{id: int, qty?: int}>}  $right
     */
    public function variationsMatch(array $left, array $right): bool
    {
        return json_encode($this->normalizeVariations($left)) === json_encode($this->normalizeVariations($right));
    }

    /** @param  array{lat?: float|null, lng?: float|null}|null  $deliveryLocation */
    private function resolveDeliveryFee(FoodStore $store, ?array $deliveryLocation): float
    {
        $distanceKm = DeliveryFeeCalculator::distanceBetween(
            $store->latitude !== null ? (float) $store->latitude : null,
            $store->longitude !== null ? (float) $store->longitude : null,
            isset($deliveryLocation['lat']) ? (float) $deliveryLocation['lat'] : null,
            isset($deliveryLocation['lng']) ? (float) $deliveryLocation['lng'] : null,
        );

        return DeliveryFeeCalculator::forStore($store, 'food', $distanceKm);
    }

  /**
   * @param  array<int>  $variantOptionIds
   */
    private function validateVariantSelections(MenuItem $menuItem, array $variantOptionIds): void
    {
        $groups = $menuItem->variantGroups;

        if ($menuItem->has_variants && $groups->isEmpty()) {
            throw ValidationException::withMessages([
                'variant_option_ids' => 'This item requires variant selections.',
            ]);
        }

        foreach ($groups as $group) {
            $selectedInGroup = $group->options
                ->whereIn('id', $variantOptionIds)
                ->where('active', true)
                ->values();

            if ($group->is_required && $selectedInGroup->count() !== 1) {
                throw ValidationException::withMessages([
                    'variant_option_ids' => "Select one option for {$group->name}.",
                ]);
            }

            if ($selectedInGroup->count() > 1) {
                throw ValidationException::withMessages([
                    'variant_option_ids' => "Select only one option for {$group->name}.",
                ]);
            }
        }

        $validOptionIds = $groups
            ->flatMap(fn (MenuItemVariantGroup $group) => $group->options->where('active', true)->pluck('id'))
            ->map(fn ($id) => (int) $id)
            ->all();

        foreach ($variantOptionIds as $optionId) {
            if (! in_array($optionId, $validOptionIds, true)) {
                throw ValidationException::withMessages([
                    'variant_option_ids' => 'Invalid variant option selected.',
                ]);
            }
        }
    }

    /**
     * @param  array<int, array{id: int, qty: int}>  $addons
     */
    private function validateAddonSelections(MenuItem $menuItem, array $addons): void
    {
        foreach ($addons as $addonSelection) {
            /** @var MenuItemAddon|null $addon */
            $addon = $menuItem->addons->firstWhere('id', $addonSelection['id']);

            if (! $addon || ! $addon->active) {
                throw ValidationException::withMessages([
                    'addons' => 'Invalid add-on selected.',
                ]);
            }

            if ($addonSelection['qty'] > $addon->max_quantity) {
                throw ValidationException::withMessages([
                    'addons' => "{$addon->name} allows a maximum of {$addon->max_quantity}.",
                ]);
            }
        }
    }

    /**
     * @param  array{variant_option_ids?: array<int>, addons?: array<int, array{id: int, qty?: int}>}  $variations
     * @return array{variant_option_ids: array<int>, addons: array<int, array{id: int, qty: int}>}
     */
    private function normalizeVariations(array $variations): array
    {
        $variantOptionIds = array_values(array_map('intval', $variations['variant_option_ids'] ?? []));
        sort($variantOptionIds);

        $addons = collect($variations['addons'] ?? [])
            ->map(fn ($addon) => [
                'id' => (int) ($addon['id'] ?? 0),
                'qty' => max(1, (int) ($addon['qty'] ?? 1)),
            ])
            ->sortBy('id')
            ->values()
            ->all();

        return [
            'variant_option_ids' => $variantOptionIds,
            'addons' => $addons,
        ];
    }

    private function applyItemDiscount(float $price, MenuItem $menuItem): float
    {
        if (! $menuItem->discount) {
            return $price;
        }

        if ($menuItem->discount_type === 'percentage') {
            return max(0, $price - ($price * ((float) $menuItem->discount / 100)));
        }

        return max(0, $price - (float) $menuItem->discount);
    }
}
