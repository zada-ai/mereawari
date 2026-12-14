<?php

namespace Modules\Grocery\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Illuminate\Support\Collection;
use Modules\Grocery\Models\GroceryProduct;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Models\GroceryStoreTag;
use Modules\Grocery\Support\GroceryGeo;

/**
 * @group Grocery-Service-Search
 *
 * Location-scoped store / product / tag search for API / user-web.
 */
class GrocerySearchService
{
    public function __construct(
        private readonly StoreDiscoveryService $storeDiscovery
    ) {
    }

    /**
     * Search nearby stores, products, and/or tags by query term.
     *
     * @param  array{q: string, lat: float, lng: float, type?: string, page?: int, per_page?: int}  $params
     */
    public function search(array $params): array
    {
        $term = trim((string) ($params['q'] ?? ''));
        $type = (string) ($params['type'] ?? 'all');
        $location = ['lat' => (float) $params['lat'], 'lng' => (float) $params['lng']];

        if ($term === '') {
            return [
                'stores' => $this->emptyPaginator($params),
                'products' => collect(),
                'tags' => collect(),
            ];
        }

        $like = '%'.$term.'%';

        return [
            'stores' => in_array($type, ['all', 'store'], true)
                ? $this->searchStores($like, $location, $params)
                : $this->emptyPaginator($params),
            'products' => in_array($type, ['all', 'product'], true)
                ? $this->searchProducts($like, $location)
                : collect(),
            'tags' => in_array($type, ['all', 'tag'], true)
                ? $this->searchTags($like, $location)
                : collect(),
        ];
    }

    /**
     * Paginated nearby open stores matching the search term.
     *
     * @param  array<string, mixed>  $params
     */
    private function searchStores(string $like, array $location, array $params): LengthAwarePaginator
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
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
            ->whereRaw("{$haversine} <= COALESCE(grocery_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius])
            ->where(function (Builder $q) use ($like) {
                $q->where('grocery_stores.name', 'like', $like)
                    ->orWhereHas('tags', fn (Builder $tag) => $tag->where('name', 'like', $like));
            })
            ->with(['activeOffers', 'timings', 'serviceLocation:id,timezone'])
            ->orderBy('distance_km');

        // Open-hours is store-timezone-local, so it can't be filtered in SQL against one
        // server-timezone "now" — filter in PHP the same way StoreDiscoveryService::paginate does.
        $openStores = $query->get()
            ->filter(fn (GroceryStore $store) => $this->storeDiscovery->isOpenNow($store))
            ->values();

        $openStores->each(function (GroceryStore $store) {
            $distance = (float) ($store->distance_km ?? 0);
            $store->setAttribute('distance_km', round($distance, 2));
            $store->setAttribute(
                'estimated_delivery_mins',
                GroceryGeo::estimateDeliveryMinutes($distance, (int) $store->preparation_time_mins)
            );
            $store->setAttribute('is_open_now', $this->storeDiscovery->isOpenNow($store));
            $store->setAttribute('has_active_offers', $store->relationLoaded('activeOffers') && $store->activeOffers->isNotEmpty());
        });

        return new Paginator(
            $openStores->slice(($page - 1) * $perPage, $perPage)->values(),
            $openStores->count(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()]
        );
    }

    /**
     * Nearby available products matching the search term (capped).
     *
     * @param  array{lat: float, lng: float}  $location
     */
    private function searchProducts(string $like, array $location): Collection
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $defaultRadius = (float) (get_settings('grocery_default_delivery_radius_km') ?: 10);
        $haversine = GroceryGeo::haversineSql();

        return GroceryProduct::query()
            ->select('grocery_products.*')
            ->join('grocery_stores', 'grocery_stores.id', '=', 'grocery_products.grocery_store_id')
            ->where('grocery_products.active', true)
            ->where('grocery_products.is_available', true)
            ->where('grocery_stores.approve', true)
            ->where('grocery_stores.active', true)
            ->where('grocery_stores.is_open', true)
            ->where('grocery_products.name', 'like', $like)
            ->whereNotNull('grocery_stores.latitude')
            ->whereNotNull('grocery_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(grocery_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius])
            ->with([
                'store:id,name,slug,logo,rating,preparation_time_mins,is_open,service_location_id',
                'store.serviceLocation:id,timezone',
            ])
            ->orderBy('grocery_products.name')
            ->limit(40)
            ->get()
            ->filter(function (GroceryProduct $product) {
                $store = $product->store;

                return $store && $this->storeDiscovery->isOpenNow($store);
            })
            ->take(20)
            ->values();
    }

    /**
     * Active store tags with nearby matching stores.
     *
     * @param  array{lat: float, lng: float}  $location
     */
    private function searchTags(string $like, array $location): Collection
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $defaultRadius = (float) (get_settings('grocery_default_delivery_radius_km') ?: 10);
        $haversine = GroceryGeo::haversineSql();

        return GroceryStoreTag::query()
            ->where('active', true)
            ->where('name', 'like', $like)
            ->whereHas('stores', function (Builder $store) use ($lat, $lng, $haversine, $defaultRadius) {
                $store->where('grocery_stores.approve', true)
                    ->where('grocery_stores.active', true)
                    ->where('grocery_stores.is_open', true)
                    ->whereNotNull('grocery_stores.latitude')
                    ->whereNotNull('grocery_stores.longitude')
                    ->whereRaw("{$haversine} <= COALESCE(grocery_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius]);
            })
            ->orderBy('sort_order')
            ->limit(20)
            ->get();
    }

    /**
     * Empty store paginator shaped like a real search page.
     *
     * @param  array<string, mixed>  $params
     */
    private function emptyPaginator(array $params): LengthAwarePaginator
    {
        return GroceryStore::query()
            ->whereRaw('1 = 0')
            ->paginate(
                min(max((int) ($params['per_page'] ?? 15), 1), 50),
                ['*'],
                'page',
                max((int) ($params['page'] ?? 1), 1)
            );
    }
}
