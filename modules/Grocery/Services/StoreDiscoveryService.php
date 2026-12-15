<?php

namespace Modules\Grocery\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Support\GroceryGeo;

/**
 * @group Grocery-Service-Store-Discovery
 *
 * Nearby store listing, filters, open-hours checks for API discovery.
 */
class StoreDiscoveryService
{
    /**
     * Paginate nearby open stores with filters and sort.
     *
     * @param  array{lat: float, lng: float, page?: int, per_page?: int, min_rating?: float, max_distance_km?: float, sort?: string}  $params
     */
    public function paginate(array $params): LengthAwarePaginator
    {
        $lat = (float) $params['lat'];
        $lng = (float) $params['lng'];
        $perPage = min(max((int) ($params['per_page'] ?? 15), 1), 50);
        $page = max((int) ($params['page'] ?? 1), 1);
        $defaultRadius = (float) (get_settings('grocery_default_delivery_radius_km') ?: 10);
        $haversine = GroceryGeo::haversineSql();

        $query = GroceryStore::query()
            ->select('grocery_stores.*')
            ->selectRaw("{$haversine} AS distance_km", [$lat, $lng, $lat])
            ->where('grocery_stores.approve', true)
            ->where('grocery_stores.active', true)
            ->where('grocery_stores.is_open', true)
            ->whereNotNull('grocery_stores.latitude')
            ->whereNotNull('grocery_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(grocery_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius]);

        $query->with(['activeOffers', 'timings', 'serviceLocation:id,timezone']);

        $this->applyFilters($query, $params, $lat, $lng, $haversine);
        $this->applySort($query, $params['sort'] ?? 'distance', $haversine, $lat, $lng);

        // Open-hours can't be filtered in SQL: each store's open/close time is local to its own
        // service location's timezone, so "now" differs per row. Filter in PHP instead.
        $openStores = $query->get()
            ->filter(fn (GroceryStore $store) => $this->isOpenNow($store))
            ->values()
            ->map(fn (GroceryStore $store) => $this->decorateStore($store));

        return $this->paginateCollection($openStores, $perPage, $page);
    }

    /**
     * Wrap a pre-fetched, already-ordered collection in a paginator for one page.
     *
     * @param  Collection<int, GroceryStore>  $items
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

    /** Whether any approved, active store's delivery radius covers this point. */
    public function hasDeliverableStoreNear(float $lat, float $lng): bool
    {
        $defaultRadius = (float) (get_settings('grocery_default_delivery_radius_km') ?: 10);
        $haversine = GroceryGeo::haversineSql();

        return GroceryStore::query()
            ->where('grocery_stores.approve', true)
            ->where('grocery_stores.active', true)
            ->whereNotNull('grocery_stores.latitude')
            ->whereNotNull('grocery_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(grocery_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius])
            ->exists();
    }

    /**
     * @param  array{lat: float, lng: float}  $location
     * @return Collection<int, GroceryStore>
     */
    public function topRated(array $location, int $limit = 8): Collection
    {
        return $this->baseNearbyQuery($location)
            ->orderByDesc('grocery_stores.rating')
            ->orderBy('distance_km')
            ->get()
            ->filter(fn (GroceryStore $store) => $this->isOpenNow($store))
            ->take($limit)
            ->values()
            ->map(fn (GroceryStore $store) => $this->decorateStore($store));
    }

    /**
     * @param  array{lat: float, lng: float}  $location
     */
    public function findVisible(int $storeId, array $location): ?GroceryStore
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $defaultRadius = (float) (get_settings('grocery_default_delivery_radius_km') ?: 10);
        $haversine = GroceryGeo::haversineSql();

        $store = GroceryStore::query()
            ->select('grocery_stores.*')
            ->selectRaw("{$haversine} AS distance_km", [$lat, $lng, $lat])
            ->where('grocery_stores.id', $storeId)
            ->where('grocery_stores.approve', true)
            ->where('grocery_stores.active', true)
            ->whereNotNull('grocery_stores.latitude')
            ->whereNotNull('grocery_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(grocery_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius])
            ->with(['timings', 'activeOffers', 'serviceLocation:id,timezone'])
            ->first();

        if (! $store || ! $this->isOpenNow($store)) {
            return null;
        }

        return $this->decorateStore($store);
    }

    /**
     * Opening hours are entered as wall-clock time local to the store's service location, so
     * "now" is evaluated in that location's timezone rather than the server's (app.timezone).
     */
    public function isOpenNow(GroceryStore $store): bool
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

        if (! $timing->opens_at || ! $timing->closes_at) {
            return true;
        }

        $now = $localNow->format('H:i:s');
        $open = (string) $timing->opens_at;
        $close = (string) $timing->closes_at;

        if ($close < $open) {
            return $now >= $open || $now <= $close;
        }

        return $now >= $open && $now <= $close;
    }

    private function baseNearbyQuery(array $location): Builder
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $defaultRadius = (float) (get_settings('grocery_default_delivery_radius_km') ?: 10);
        $haversine = GroceryGeo::haversineSql();

        $query = GroceryStore::query()
            ->select('grocery_stores.*')
            ->selectRaw("{$haversine} AS distance_km", [$lat, $lng, $lat])
            ->where('grocery_stores.approve', true)
            ->where('grocery_stores.active', true)
            ->where('grocery_stores.is_open', true)
            ->whereNotNull('grocery_stores.latitude')
            ->whereNotNull('grocery_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(grocery_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius])
            ->with(['activeOffers', 'timings', 'serviceLocation:id,timezone']);

        return $query;
    }

    /**
     * @param  array<string, mixed>  $params
     */
    private function applyFilters(Builder $query, array $params, float $lat, float $lng, string $haversine): void
    {
        if (! empty($params['min_rating'])) {
            $query->where('grocery_stores.rating', '>=', (float) $params['min_rating']);
        }

        if (! empty($params['max_distance_km'])) {
            $query->whereRaw("{$haversine} <= ?", [$lat, $lng, $lat, (float) $params['max_distance_km']]);
        }

        if (! empty($params['tag_id'])) {
            $tagIds = array_map('intval', (array) $params['tag_id']);
            $query->whereHas('tags', fn ($tagQuery) => $tagQuery->whereIn('grocery_store_tags.id', $tagIds));
        }
    }

    private function applySort(Builder $query, string $sort, string $haversine, float $lat, float $lng): void
    {
        match ($sort) {
            'rating' => $query->orderByDesc('grocery_stores.rating')->orderBy('distance_km'),
            'popular' => $query->withCount('orders')->orderByDesc('orders_count')->orderByDesc('grocery_stores.rating'),
            default => $query->orderBy('distance_km'),
        };
    }

    private function decorateStore(GroceryStore $store): GroceryStore
    {
        $distance = (float) ($store->distance_km ?? 0);
        $store->setAttribute('distance_km', round($distance, 2));
        $store->setAttribute(
            'estimated_delivery_mins',
            GroceryGeo::estimateDeliveryMinutes($distance, (int) $store->preparation_time_mins)
        );
        $store->setAttribute('is_open_now', $this->isOpenNow($store));
        $store->setAttribute('has_active_offers', $store->relationLoaded('activeOffers') && $store->activeOffers->isNotEmpty());

        return $store;
    }
}
