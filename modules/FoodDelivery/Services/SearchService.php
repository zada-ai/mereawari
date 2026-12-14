<?php

namespace Modules\FoodDelivery\Services;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator as Paginator;
use Modules\FoodDelivery\Models\Cuisine;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuItem;
use Modules\FoodDelivery\Support\FoodGeo;

/**
 * @group Food-Service-Search
 *
 * Location-scoped restaurant / menu / cuisine search for API / user-web.
 */
class SearchService
{
    /**
     * SearchService constructor.
     *
     * @param StoreDiscoveryService $storeDiscovery
     */
    public function __construct(
        private readonly StoreDiscoveryService $storeDiscovery
    ) {}

    /**
     * Search nearby restaurants, menu items, and/or cuisines by query term.
     *
     * @param  array{
     *   q: string,
     *   lat: float,
     *   lng: float,
     *   type?: string,
     *   page?: int,
     *   per_page?: int
     * }  $params
     */
    public function search(array $params): array
    {
        $term = trim((string) ($params['q'] ?? ''));
        $type = (string) ($params['type'] ?? 'all');
        $location = ['lat' => (float) $params['lat'], 'lng' => (float) $params['lng']];

        if ($term === '') {
            return [
                'restaurants' => $this->emptyPaginator($params),
                'menu_items' => collect(),
                'cuisines' => collect(),
            ];
        }

        $like = '%'.$term.'%';

        return [
            'restaurants' => in_array($type, ['all', 'restaurant'], true)
                ? $this->searchRestaurants($like, $location, $params)
                : $this->emptyPaginator($params),
            'menu_items' => in_array($type, ['all', 'item'], true)
                ? $this->searchMenuItems($like, $location)
                : collect(),
            'cuisines' => in_array($type, ['all', 'cuisine'], true)
                ? $this->searchCuisines($like, $location)
                : collect(),
        ];
    }

    /**
     * Paginated nearby open restaurants matching the search term.
     *
     * @param  array<string, mixed>  $params
     */
    private function searchRestaurants(string $like, array $location, array $params): LengthAwarePaginator
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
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
            ->where(function (Builder $q) use ($like) {
                $q->where('food_stores.name', 'like', $like)
                    ->orWhereHas('cuisines', fn (Builder $cuisine) => $cuisine->where('name', 'like', $like));
            })
            ->with(['cuisines:id,name,image', 'activeOffers', 'timings', 'serviceLocation:id,timezone'])
            ->orderBy('distance_km');

        // Open-hours is store-timezone-local, so it can't be filtered in SQL against one
        // server-timezone "now" — filter in PHP the same way StoreDiscoveryService::paginate does.
        $openStores = $query->get()
            ->filter(fn (FoodStore $store) => $this->storeDiscovery->isOpenNow($store))
            ->values();

        $openStores->each(function (FoodStore $store) {
            $distance = (float) ($store->distance_km ?? 0);
            $store->setAttribute('distance_km', round($distance, 2));
            $store->setAttribute(
                'estimated_delivery_mins',
                FoodGeo::estimateDeliveryMinutes($distance, (int) $store->preparation_time_mins)
            );
            $store->setAttribute('has_active_offers', $store->activeOffers?->isNotEmpty() ?? false);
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
     * Nearby available menu items matching the search term (capped).
     *
     * @param  array{lat: float, lng: float}  $location
     */
    private function searchMenuItems(string $like, array $location): \Illuminate\Support\Collection
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $defaultRadius = (float) (get_settings('food_default_delivery_radius_km') ?: 5);
        $haversine = FoodGeo::haversineSql();

        return MenuItem::query()
            ->select('food_menu_items.*')
            ->join('food_stores', 'food_stores.id', '=', 'food_menu_items.food_store_id')
            ->where('food_menu_items.active', true)
            ->where('food_menu_items.is_available', true)
            ->where('food_stores.approve', true)
            ->where('food_stores.active', true)
            ->where('food_stores.is_open', true)
            ->where('food_menu_items.name', 'like', $like)
            ->whereNotNull('food_stores.latitude')
            ->whereNotNull('food_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(food_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius])
            ->with([
                'store:id,name,slug,logo,rating,preparation_time_mins,is_open,service_location_id',
                'store.serviceLocation:id,timezone',
            ])
            ->orderBy('food_menu_items.name')
            ->limit(40)
            ->get()
            ->filter(function (MenuItem $item) {
                $store = $item->store;
                return $store && $this->storeDiscovery->isOpenNow($store);
            })
            ->take(20)
            ->values();
    }

    /**
     * Active cuisines with nearby matching stores.
     *
     * @param  array{lat: float, lng: float}  $location
     */
    private function searchCuisines(string $like, array $location): \Illuminate\Support\Collection
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $defaultRadius = (float) (get_settings('food_default_delivery_radius_km') ?: 5);
        $haversine = FoodGeo::haversineSql();

        return Cuisine::query()
            ->select('food_cuisines.*')
            ->where('food_cuisines.active', true)
            ->where('food_cuisines.name', 'like', $like)
            ->whereHas('stores', function (Builder $store) use ($lat, $lng, $haversine, $defaultRadius) {
                $store->where('food_stores.approve', true)
                    ->where('food_stores.active', true)
                    ->where('food_stores.is_open', true)
                    ->whereNotNull('food_stores.latitude')
                    ->whereNotNull('food_stores.longitude')
                    ->whereRaw("{$haversine} <= COALESCE(food_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius]);
            })
            ->orderBy('sort_order')
            ->limit(20)
            ->get();
    }

    /**
     * Empty restaurant paginator shaped like a real search page.
     *
     * @param  array<string, mixed>  $params
     */
    private function emptyPaginator(array $params): LengthAwarePaginator
    {
        return FoodStore::query()
            ->whereRaw('1 = 0')
            ->paginate(
                min(max((int) ($params['per_page'] ?? 15), 1), 50),
                ['*'],
                'page',
                max((int) ($params['page'] ?? 1), 1)
            );
    }
}
