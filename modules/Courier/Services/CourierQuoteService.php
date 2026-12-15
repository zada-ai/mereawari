<?php

namespace Modules\Courier\Services;

use App\Support\Geo\Haversine;
use Modules\Courier\Enums\CourierServiceLevel;
use Modules\Courier\Enums\CourierStopType;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierParcelCategory;
use Modules\Courier\Models\CourierPricingRule;
use Modules\Courier\Models\CourierSizeTier;

/**
 * @group Courier-Service-Quote
 *
 * Prices a courier job: base + per-km + per-extra-stop + size-tier add-ons.
 * Used by both customer (remart-user) and dispatcher job creation.
 */
class CourierQuoteService
{
    public function __construct(
        private readonly CourierSettingsService $settings,
        private readonly ?CourierRouteDistance $routes = null,
    ) {
    }

    /**
     * @param  array{
     *   stops: list<array{type: string, latitude: float|int|string, longitude: float|int|string}>,
     *   parcels: list<array<string, mixed>>,
     *   zone_id?: ?string, vehicle_type_id?: ?string, service_level?: ?string, cod_amount?: float|int|string|null
     * }  $input  Stops are in route order.
     * @return array<string, mixed> Fields matching courier_orders pricing columns, plus per-parcel tier ids.
     */
    public function quote(array $input): array
    {
        $stops = array_values($input['stops'] ?? []);
        $parcels = array_values($input['parcels'] ?? []);
        $this->assertShape($stops, $parcels);

        $serviceLevel = $input['service_level'] ?? CourierServiceLevel::Standard->value;
        $rule = $this->resolveRule($input['zone_id'] ?? null, $input['vehicle_type_id'] ?? null, $serviceLevel);

        // The public price calculator never spends on the map provider's directions API: straight line x road factor.
        $distanceKm = ! empty($input['estimate_only']) ? $this->estimatedDistanceKm($stops) : $this->routeDistanceKm($stops);
        $extraStops = max(count($stops) - 2, 0);

        $tierIds = [];
        $categoryIds = [];
        $categoryFares = [];
        $parcelFares = [];
        $sizeFare = 0.0;
        foreach ($parcels as $i => $parcel) {
            $tier = $this->resolveSizeTier($parcel);
            $category = $this->resolveCategory($parcel);
            $tierIds[$i] = $tier?->id;
            $categoryIds[$i] = $category?->id;
            $categoryFares[$i] = round((float) ($category?->surcharge ?? 0), 2);
            // The category surcharge is a per-parcel add-on like the size tier, so it rides in the same figure.
            $parcelFares[$i] = round((float) ($tier?->fare_amount ?? 0) + $categoryFares[$i], 2);
            $sizeFare += $parcelFares[$i];
        }

        // A promo code is judged against the fare it would discount, which price() only knows midway.
        $promo = null;
        $discountFor = empty($input['promo_code']) ? null : function (float $subtotal) use ($input, $serviceLevel, &$promo) {
            $promo = app(CourierPromoService::class)->evaluate(
                (string) $input['promo_code'],
                isset($input['user_id']) ? (int) $input['user_id'] : null,
                $subtotal,
                $input['zone_id'] ?? null,
                $serviceLevel,
            );

            return $promo['discount'];
        };

        $pricing = $this->price(
            $rule,
            $distanceKm,
            $extraStops,
            $sizeFare,
            (float) ($input['cod_amount'] ?? 0),
            $serviceLevel === CourierServiceLevel::Express->value,
            $this->settings->float('courier_service_tax_percent', 0),
            $discountFor
        );

        return $pricing + [
            'promo_code_id' => $promo['promo']->id ?? null,
            'promo_code' => $promo['promo']->code ?? null,
            'service_level' => $serviceLevel,
            'pricing_rule_id' => $rule->id,
            'parcel_size_tier_ids' => $tierIds,
            'parcel_category_ids' => $categoryIds,
            'parcel_category_fares' => $categoryFares,
            // What each parcel's size + category actually cost, saved on the parcel so a refund never depends on later edits.
            'parcel_size_fares' => $parcelFares,
        ];
    }

    /** Optional. A named category must be active and carried; blocked ones cannot be ordered. */
    public function resolveCategory(array $parcel): ?CourierParcelCategory
    {
        if (empty($parcel['category_id'])) {
            return null;
        }

        $category = CourierParcelCategory::query()->where('active', true)->find($parcel['category_id'])
            ?? throw new CourierException('invalid_category', 'Unknown parcel category.');

        if ($category->blocked) {
            throw new CourierException('category_not_allowed', 'We cannot carry that kind of item.');
        }

        return $category;
    }

    /**
     * Pure pricing math (no DB). Components always sum:
     * base + distance + extra_stop + size + surcharge - discount + tax = total.
     *
     * `$discountFor` receives the fare before tax and returns a promo discount (capped to that fare). The
     * platform funds it: the driver's share is worked out on the full fare, so the platform's share is the
     * commission minus the discount (it can go negative) and driver + platform = the discounted fare.
     *
     * @return array<string, float>
     */
    public function price(
        CourierPricingRule $rule,
        float $distanceKm,
        int $extraStops,
        float $sizeFare,
        float $codAmount = 0,
        bool $express = false,
        float $taxPercent = 0,
        ?\Closure $discountFor = null
    ): array {
        $base = (float) $rule->base_fare;
        $distanceFare = max($distanceKm - (float) $rule->base_distance_km, 0) * (float) $rule->per_km_fare;

        if ($express && (float) $rule->express_multiplier > 1) {
            $multiplier = (float) $rule->express_multiplier;
            $base *= $multiplier;
            $distanceFare *= $multiplier;
        }

        $extraStopFare = $extraStops * (float) $rule->per_extra_stop_fare;
        $surcharge = $codAmount * (float) $rule->cod_fee_percent / 100;
        $codFee = $surcharge; // the handling fee on its own, before any minimum-fare top-up

        $subtotal = $base + $distanceFare + $extraStopFare + $sizeFare + $surcharge;
        if ($subtotal < (float) $rule->min_fare) {
            $surcharge += (float) $rule->min_fare - $subtotal;
            $subtotal = (float) $rule->min_fare;
        }

        $discount = $discountFor ? round(max(min((float) $discountFor($subtotal), $subtotal), 0), 2) : 0.0;
        $taxable = $subtotal - $discount;
        $tax = $taxable * $taxPercent / 100;
        $platformFull = $subtotal * (float) $rule->platform_commission_percent / 100;
        $driver = round($subtotal - $platformFull, 2);

        return [
            'distance_km' => round($distanceKm, 2),
            'base_fare' => round($base, 2),
            'distance_fare' => round($distanceFare, 2),
            'extra_stop_fare' => round($extraStopFare, 2),
            'size_fare' => round($sizeFare, 2),
            'surcharge' => round($surcharge, 2),
            'cod_fee' => round($codFee, 2),
            'discount' => $discount,
            'service_tax' => round($tax, 2),
            'total_price' => round($taxable + $tax, 2),
            'platform_amount' => round($taxable - $driver, 2),
            'driver_amount' => $driver,
        ];
    }

    /**
     * Most specific active rule wins: (zone+vehicle) > zone > vehicle > global.
     * Falls back to the standard service level when the requested one has no rule.
     */
    public function resolveRule(?string $zoneId, ?string $vehicleTypeId, string $serviceLevel): CourierPricingRule
    {
        foreach (array_unique([$serviceLevel, CourierServiceLevel::Standard->value]) as $level) {
            $candidates = CourierPricingRule::query()
                ->where('active', true)
                ->where('service_level', $level)
                ->where(fn ($q) => $q->whereNull('zone_id')->orWhere('zone_id', $zoneId))
                ->where(fn ($q) => $q->whereNull('vehicle_type_id')->orWhere('vehicle_type_id', $vehicleTypeId))
                ->get();

            $best = $candidates
                ->sortByDesc(fn (CourierPricingRule $r) => ($r->zone_id ? 2 : 0) + ($r->vehicle_type_id ? 1 : 0))
                ->first();

            if ($best) {
                return $best;
            }
        }

        throw new CourierException('no_pricing_rule', 'Courier pricing is not configured for this area.');
    }

    /** Explicit tier id wins; otherwise the smallest active tier the parcel fits in. */
    public function resolveSizeTier(array $parcel): ?CourierSizeTier
    {
        if (! empty($parcel['size_tier_id'])) {
            return CourierSizeTier::query()->where('active', true)->find($parcel['size_tier_id'])
                ?? throw new CourierException('invalid_size_tier', 'Unknown parcel size.');
        }

        $weight = isset($parcel['weight_kg']) ? (float) $parcel['weight_kg'] : null;
        $dims = [
            'max_length_cm' => $parcel['length_cm'] ?? null,
            'max_width_cm' => $parcel['width_cm'] ?? null,
            'max_height_cm' => $parcel['height_cm'] ?? null,
        ];

        $tiers = CourierSizeTier::query()->where('active', true)->orderBy('sort_order')->orderBy('id')->get();
        if ($tiers->isEmpty()) {
            return null;
        }

        $fit = $tiers->first(function (CourierSizeTier $tier) use ($weight, $dims) {
            if ($weight !== null && $tier->max_weight_kg !== null && $weight > (float) $tier->max_weight_kg) {
                return false;
            }
            foreach ($dims as $column => $value) {
                if ($value !== null && $tier->{$column} !== null && (float) $value > (float) $tier->{$column}) {
                    return false;
                }
            }

            return true;
        });

        return $fit ?? throw new CourierException('parcel_too_large', 'Parcel exceeds the largest supported size.');
    }

    /**
     * Distance to price: real road distance from the map provider when we can get it, otherwise a
     * straight-line estimate scaled by the configured road factor. Pricing never fails on a map outage.
     */
    public function routeDistanceKm(array $stops): float
    {
        $road = $this->routes?->km($stops);
        if ($road !== null && $road > 0) {
            return $road;
        }

        return $this->estimatedDistanceKm($stops);
    }

    /** Straight-line leg distances along the route, scaled by the configured road factor. */
    public function estimatedDistanceKm(array $stops): float
    {
        $total = 0.0;
        for ($i = 1; $i < count($stops); $i++) {
            $total += $this->haversineKm(
                (float) $stops[$i - 1]['latitude'], (float) $stops[$i - 1]['longitude'],
                (float) $stops[$i]['latitude'], (float) $stops[$i]['longitude'],
            );
        }

        return $total * max($this->settings->float('courier_distance_factor', 1.3), 1.0);
    }

    public function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return Haversine::EARTH_RADIUS_KM * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function assertShape(array $stops, array $parcels): void
    {
        if (count($stops) < 2) {
            throw new CourierException('too_few_stops', 'A courier job needs at least a pickup and a drop-off.');
        }
        if ($parcels === []) {
            throw new CourierException('no_parcels', 'A courier job needs at least one parcel.');
        }

        $types = array_column($stops, 'type');
        if (! in_array(CourierStopType::Pickup->value, $types, true) || ! in_array(CourierStopType::Dropoff->value, $types, true)) {
            throw new CourierException('invalid_stops', 'A courier job needs at least one pickup and one drop-off.');
        }
    }
}
