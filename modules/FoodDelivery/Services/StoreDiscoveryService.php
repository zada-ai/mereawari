<?php

namespace Modules\FoodDelivery\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Support\FoodGeo;

/**
 * @group Food-Service-Store-Discovery
 *
 * Nearby store listing, filters, open-hours checks for API / user-web discovery.
 */
class StoreDiscoveryService
{
    /**
     * Paginate nearby open stores with filters and sort.
     *
     * @param  array{
     *   lat: float,
     *   lng: float,
     *   page?: int,
     *   per_page?: int,
     *   cuisine_id?: array<int>,
     *   min_rating?: float,
     *   max_distance_km?: float,
     *   max_delivery_mins?: int,
     *   has_offers?: bool,
     *   sort?: string
     * }  $params
     */
    public function paginate(array $params): LengthAwarePaginator
    {
        $lat = (float) $params['lat'];
        $lng = (float) $params['lng'];
        $perPage = min(max((int) ($params['per_page'] ?? 15), 1), 50);
        $page = max((int) ($params['page'] ?? 1), 1);
        $defaultRadius = (float) (get_settings('food_default_delivery_radius_km') ?: 5);
        $haversine = FoodGeo::haversineSql();

        $query = FoodStore::query()
            ->select('food_stores.*')
            ->selectRaw("{$haversine} AS distance_km", [$lat, $lng, $lat])
            ->where('food_stores.approve', true)
            ->where('food_stores.active', true)
            ->where('food_stores.is_open', true)
            ->whereNotNull('food_stores.latitude')
            ->whereNotNull('food_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(food_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius])
            ->with(['cuisines:id,name,image', 'activeOffers', 'timings', 'serviceLocation:id,timezone']);

        $this->applyFilters($query, $params, $lat, $lng, $haversine);
        $this->applySort($query, $params['sort'] ?? 'distance', $haversine, $lat, $lng);

        // Open-hours can't be filtered in SQL: each store's open/close time is local to its own
        // service location's timezone, so "now" differs per row. Filter in PHP instead.
        $openStores = $query->get()->filter(fn (FoodStore $store) => $this->isOpenNow($store))->values();

        $openStores->each(function (FoodStore $store) {
            $distance = (float) ($store->distance_km ?? 0);
            $store->setAttribute('distance_km', round($distance, 2));
            $store->setAttribute(
                'estimated_delivery_mins',
                FoodGeo::estimateDeliveryMinutes($distance, (int) $store->preparation_time_mins)
            );
            $store->setAttribute('has_active_offers', $store->relationLoaded('activeOffers') && $store->activeOffers->isNotEmpty());
        });

        return $this->paginateCollection($openStores, $perPage, $page);
    }

    /**
     * Wrap a pre-fetched, already-ordered collection in a paginator for one page.
     *
     * @param  Collection<int, FoodStore>  $items
     */
    private function paginateCollection(Collection $items, int $perPage, int $page): LengthAwarePaginator
    {
        return new Paginator(
            $items->slice(($page - 1) * $perPage, $perPage)->values(),
            $items->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()]
        );
    }

    /**
     * Whether any approved, active store's delivery radius covers this point. Used for the
     * home-screen "is this location serviceable" check — deliberately ignores is_open, since
     * a store being closed right now shouldn't make the whole area look unserviceable (the
     * taxi zone-coverage check this mirrors has the same "region", not "right now", semantics).
     */
    public function hasDeliverableStoreNear(float $lat, float $lng): bool
    {
        $defaultRadius = (float) (get_settings('food_default_delivery_radius_km') ?: 5);
        $haversine = FoodGeo::haversineSql();

        return FoodStore::query()
            ->where('food_stores.approve', true)
            ->where('food_stores.active', true)
            ->whereNotNull('food_stores.latitude')
            ->whereNotNull('food_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(food_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius])
            ->exists();
    }

    /**
     * Nearby stores ordered by rating for home/discovery carousels.
     *
     * @param  array{lat: float, lng: float}  $location
     * @return Collection<int, FoodStore>
     */
    public function topRated(array $location, int $limit = 8): Collection
    {
        return $this->baseNearbyQuery($location)
            ->orderByDesc('food_stores.rating')
            ->orderBy('distance_km')
            ->get()
            ->filter(fn (FoodStore $store) => $this->isOpenNow($store))
            ->take($limit)
            ->values()
            ->map(fn (FoodStore $store) => $this->decorateStore($store));
    }

    /**
     * Nearby stores ordered by order volume for home/discovery carousels.
     *
     * @param  array{lat: float, lng: float}  $location
     * @return Collection<int, FoodStore>
     */
    public function popular(array $location, int $limit = 8): Collection
    {
        return $this->baseNearbyQuery($location)
            ->withCount('orders')
            ->orderByDesc('orders_count')
            ->orderByDesc('food_stores.rating')
            ->get()
            ->filter(fn (FoodStore $store) => $this->isOpenNow($store))
            ->take($limit)
            ->values()
            ->map(fn (FoodStore $store) => $this->decorateStore($store));
    }

    /**
     * Single store in delivery range and open now, or null if not visible.
     *
     * @param  array{lat: float, lng: float}  $location
     */
    public function findVisible(int $storeId, array $location): ?FoodStore
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $defaultRadius = (float) (get_settings('food_default_delivery_radius_km') ?: 5);
        $haversine = FoodGeo::haversineSql();

        $store = FoodStore::query()
            ->select('food_stores.*')
            ->selectRaw("{$haversine} AS distance_km", [$lat, $lng, $lat])
            ->where('food_stores.id', $storeId)
            ->where('food_stores.approve', true)
            ->where('food_stores.active', true)
            ->whereNotNull('food_stores.latitude')
            ->whereNotNull('food_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(food_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius])
            ->with(['cuisines', 'activeOffers', 'timings', 'serviceLocation:id,timezone'])
            ->first();

        if (! $store) {
            return null;
        }

        if (! $this->isOpenNow($store)) {
            return null;
        }

        return $this->decorateStore($store);
    }

    /**
     * Whether the store flag and today's timing window say it is open.
     *
     * Opening hours are entered as wall-clock time local to the store's service location, so
     * "now" is evaluated in that location's timezone rather than the server's (app.timezone).
     */
    public function isOpenNow(FoodStore $store): bool
    {
        if (! $store->is_open) {
            return false;
        }

        $store->loadMissing(['timings', 'serviceLocation']);
        
        $timezone = $store->serviceLocation?->timezone ?: config('app.timezone');

        $localNow = now($timezone);


        $timing = $store->timings->firstWhere('day_of_week', (int) $localNow->dayOfWeek);

        if (! $timing) {
            return true;
        }

        if ($timing->is_closed) {
            return false;
        }

        if (! $timing->open_time || ! $timing->close_time) {
            return true;
        }

        $now = $localNow->format('H:i:s');
        $open = (string) $timing->open_time;
        $close = (string) $timing->close_time;

        // Overnight spans (e.g. 22:00 → 02:00).
        if ($close < $open) {
            return $now >= $open || $now <= $close;
        }

        return $now >= $open && $now <= $close;
    }

    /**
     * Base query for approved/active/open stores within delivery radius.
     *
     * @param  array{lat: float, lng: float}  $location
     */
    private function baseNearbyQuery(array $location): Builder
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $defaultRadius = (float) (get_settings('food_default_delivery_radius_km') ?: 5);
        $haversine = FoodGeo::haversineSql();

        $query = FoodStore::query()
            ->select('food_stores.*')
            ->selectRaw("{$haversine} AS distance_km", [$lat, $lng, $lat])
            ->where('food_stores.approve', true)
            ->where('food_stores.active', true)
            ->where('food_stores.is_open', true)
            ->whereNotNull('food_stores.latitude')
            ->whereNotNull('food_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(food_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius])
            ->with(['cuisines:id,name,image', 'activeOffers', 'timings', 'serviceLocation:id,timezone']);

        return $query;
    }

    /**
     * Apply cuisine/rating/distance/ETA/offer filters onto the store query.
     *
     * @param  array<string, mixed>  $params
     */
    private function applyFilters(Builder $query, array $params, float $lat, float $lng, string $haversine): void
    {
        if (! empty($params['cuisine_id'])) {
            $cuisineIds = array_map('intval', (array) $params['cuisine_id']);
            $query->whereHas('cuisines', fn (Builder $q) => $q->whereIn('food_cuisines.id', $cuisineIds));
        }

        if (! empty($params['min_rating'])) {
            $query->where('food_stores.rating', '>=', (float) $params['min_rating']);
        }

        if (! empty($params['max_distance_km'])) {
            $query->whereRaw("{$haversine} <= ?", [$lat, $lng, $lat, (float) $params['max_distance_km']]);
        }

        if (! empty($params['max_delivery_mins'])) {
            $max = (int) $params['max_delivery_mins'];
            $query->whereRaw(
                '(food_stores.preparation_time_mins + (3 * '.$haversine.')) <= ?',
                [$lat, $lng, $lat, $max]
            );
        }

        if (! empty($params['has_offers'])) {
            $query->whereHas('offers', fn (Builder $q) => $q->active());
        }
    }

    /** Order by distance, rating, delivery time, or popularity. */
    private function applySort(Builder $query, string $sort, string $haversine, float $lat, float $lng): void
    {
        match ($sort) {
            'rating' => $query->orderByDesc('food_stores.rating')->orderBy('distance_km'),
            'delivery_time' => $query->orderByRaw('(food_stores.preparation_time_mins + (3 * '.$haversine.')) asc', [$lat, $lng, $lat]),
            'popular' => $query->withCount('orders')->orderByDesc('orders_count')->orderByDesc('food_stores.rating'),
            default => $query->orderBy('distance_km'),
        };
    }

    /** Attach distance, ETA, offers, and open-now attributes for API payloads. */
    private function decorateStore(FoodStore $store): FoodStore
    {
        $distance = (float) ($store->distance_km ?? 0);
        $store->setAttribute('distance_km', round($distance, 2));
        $store->setAttribute(
            'estimated_delivery_mins',
            FoodGeo::estimateDeliveryMinutes($distance, (int) $store->preparation_time_mins)
        );
        $store->setAttribute('has_active_offers', $store->relationLoaded('activeOffers') && $store->activeOffers->isNotEmpty());
        $store->setAttribute('is_open_now', $this->isOpenNow($store));

        return $store;
    }
}
