<?php

namespace App\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * @group Service-Home-Offers
 *
 * "Today's flash deals & offers" for the customer app's Home: the promo codes of every delivery service that is
 * installed and switched on (food, grocery, pharmacy, marketplace, courier), in one list. The services' own promo
 * endpoints only answer for a cart, so Home reads their promo tables here instead. A code is listed when it is
 * active and in date, its store (if it belongs to one) is open for business, it has uses left, and the signed-in
 * customer has not used it up. A service that is off, missing or failing simply contributes nothing.
 *
 * Taxi / ride promos are not merged here; the app already lists those from the ride promo endpoint.
 */
class HomeOffersService
{
    public const MAX_LIMIT = 30;

    /**
     * module => promo model, add-on setting key, config key, store model, and the promo table's column names.
     *
     * @var array<string, array<string, string|null>>
     */
    public const SOURCES = [
        'food' => ['promo' => 'Modules\\FoodDelivery\\Models\\FoodPromoCode', 'store' => 'Modules\\FoodDelivery\\Models\\FoodStore', 'setting' => 'food-delivery-addon', 'config' => 'food-delivery.setting_key', 'store_col' => 'store_id', 'usage_fk' => 'promo_code_id'],
        'grocery' => ['promo' => 'Modules\\Grocery\\Models\\GroceryPromoCode', 'store' => 'Modules\\Grocery\\Models\\GroceryStore', 'setting' => 'grocery-delivery-addon', 'config' => 'grocery.setting_key', 'store_col' => 'store_id', 'usage_fk' => 'promo_code_id'],
        'pharmacy' => ['promo' => 'Modules\\Pharmacy\\Models\\PharmacyPromoCode', 'store' => 'Modules\\Pharmacy\\Models\\PharmacyStore', 'setting' => 'pharmacy-delivery-addon', 'config' => 'pharmacy.setting_key', 'store_col' => 'store_id', 'usage_fk' => 'promo_code_id'],
        'ecommerce' => ['promo' => 'Modules\\Ecommerce\\Models\\EcommercePromoCode', 'store' => 'Modules\\Ecommerce\\Models\\EcommerceStore', 'setting' => 'ecommerce-addon', 'config' => 'ecommerce.setting_key', 'store_col' => 'ecommerce_store_id', 'usage_fk' => 'ecommerce_promo_code_id'],
        'courier' => ['promo' => 'Modules\\Courier\\Models\\CourierPromoCode', 'store' => null, 'setting' => 'courier-delivery-addon', 'config' => 'courier.setting_key', 'store_col' => null, 'usage_fk' => 'promo_code_id'],
    ];

    /**
     * @return list<array<string, mixed>> best discount first, at most $limit
     */
    public function forCustomer(?int $userId, int $limit = 20): array
    {
        $limit = min(max($limit, 1), self::MAX_LIMIT);
        $offers = [];
        foreach (self::SOURCES as $module => $source) {
            array_push($offers, ...$this->fromModule($module, $source, $userId));
        }

        // Percent deals before flat ones (flat amounts are in the customer's currency and can't be ranked against
        // a percentage), bigger first; soonest to expire breaks ties.
        usort($offers, fn ($a, $b) => [$a['type'] === 'percent' ? 0 : 1, -$a['value'], $a['ends_at'] ?? '9999']
            <=> [$b['type'] === 'percent' ? 0 : 1, -$b['value'], $b['ends_at'] ?? '9999']);

        return array_slice($offers, 0, $limit);
    }

    /**
     * @param  array<string, string|null>  $source
     * @return list<array<string, mixed>>
     */
    private function fromModule(string $module, array $source, ?int $userId): array
    {
        if (! class_exists($source['promo']) || (int) get_settings(config($source['config'], $source['setting'])) !== 1) {
            return [];
        }

        try {
            $query = $source['promo']::query();
            $query->where('active', true)
            ->where(function ($q) {
                $q->whereNull('ends_at')
                    ->orWhere('ends_at', '>=', now());
            });
            if ($module === 'ecommerce') {
                // Marketplace sellers choose whether a coupon is advertised.
                $query->where('show_as_offer', true);
            }
            // Only codes that apply to the whole order show on Home; item-scoped ones need the right item in the cart.
            if ($module !== 'courier') {
                $query->where(fn ($q) => $q->whereNull('discount_target')->orWhere('discount_target', 'order'));
            }

            $storeNames = [];
            $storeCol = $source['store_col'];
            if ($storeCol !== null) {
                $open = $source['store']::query()->where('active', true)->where('approve', true);
                $storeIds = (clone $query)->whereNotNull($storeCol)->pluck($storeCol)->unique()->all();
                $storeNames = $storeIds === [] ? [] : $open->whereIn('id', $storeIds)->pluck('name', 'id')->all();
            }

            $rows = $query->orderByDesc('id')->limit(60)->get();
        } catch (Throwable $e) {
            Log::warning('home offers: module failed', ['module' => $module, 'error' => $e->getMessage()]);

            return [];
        }

        $offers = [];
        foreach ($rows as $promo) {
            $storeId = $storeCol !== null ? $promo->{$storeCol} : null;
            if ($storeId !== null && ! isset($storeNames[$storeId])) {
                continue; // its store is closed, unapproved or gone
            }
            if (! $this->hasUsesLeft($module, $promo, $userId)) {
                continue;
            }
            $offers[] = $this->present($module, $promo, $storeId !== null ? ['id' => (int) $storeId, 'name' => (string) $storeNames[$storeId]] : null);
        }

        return $offers;
    }

    private function hasUsesLeft(string $module, Model $promo, ?int $userId): bool
    {
        try {
            if ($module === 'courier') {
                if ($promo->total_uses_limit !== null && $promo->activeUsages()->count() >= $promo->total_uses_limit) {
                    return false;
                }
                if ($userId !== null) {
                    $mine = $promo->activeUsages()->where('user_id', $userId)->count();
                    if ($promo->first_order_only && $mine > 0) {
                        return false;
                    }
                    if ($promo->per_user_limit !== null && $mine >= $promo->per_user_limit) {
                        return false;
                    }
                }

                return true;
            }

            if ($promo->total_uses_limit !== null && $promo->totalUsesCount() >= $promo->total_uses_limit) {
                return false;
            }

            return $userId === null || $promo->per_user_limit === null || $promo->usesCountForUser($userId) < $promo->per_user_limit;
        } catch (Throwable $e) {
            return true;
        }
    }

    /**
     * @param  array{id: int, name: string}|null  $store
     * @return array<string, mixed>
     */
    private function present(string $module, Model $promo, ?array $store): array
    {
        $courier = $module === 'courier';
        $percent = in_array($promo->type, ['percentage', 'percent'], true);
        $min = (float) ($courier ? $promo->min_fare : $promo->min_order_value);
        $max = $courier ? $promo->max_discount : $promo->max_discount_amount;

        return [
            'module' => $module,
            'code' => (string) $promo->code,
            'type' => $percent ? 'percent' : 'flat',
            'value' => (float) $promo->value,
            'min_order' => $min,
            'max_discount' => $max !== null ? (float) $max : null,
            'starts_at' => $promo->starts_at?->toIso8601String(),
            'ends_at' => $promo->ends_at?->toIso8601String(),
            'store' => $store,
        ];
    }
}
