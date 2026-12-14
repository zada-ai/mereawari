<?php

namespace Modules\FoodDelivery\Services;

use Modules\FoodDelivery\Models\Cuisine;
use Modules\FoodDelivery\Models\FoodBanner;
use Modules\FoodDelivery\Support\FoodGeo;

/**
 * @group Food-Service-Home-Page
 *
 * Assemble banners, top/popular stores, and cuisines for API / user-web home.
 */
class HomePageService
{
    /**
     * HomePageService constructor.
     *
     * @param StoreDiscoveryService $storeDiscovery
     */
    public function __construct(
        private readonly StoreDiscoveryService $storeDiscovery
    ) {}

    /**
     * Home feed payload for the customer's delivery location.
     *
     * @param  array{lat: float, lng: float}  $location
     * @return array<string, mixed>
     */
    public function build(array $location): array
    {
        $banners = FoodBanner::query()
            ->active()
            ->orderBy('sort_order')
            ->limit(10)
            ->get();

        $topRestaurants = $this->storeDiscovery->topRated($location, 8);
        $popularRestaurants = $this->storeDiscovery->popular($location, 8);
        $popularCuisines = $this->popularCuisines($location, 12);

        return [
            'location' => $location,
            'banners' => $banners,
            'top_restaurants' => $topRestaurants,
            'popular_restaurants' => $popularRestaurants,
            'popular_cuisines' => $popularCuisines,
        ];
    }

    /**
     * Cuisines ranked by count of nearby open stores.
     *
     * @param  array{lat: float, lng: float}  $location
     */
    private function popularCuisines(array $location, int $limit): \Illuminate\Support\Collection
    {
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $defaultRadius = (float) (get_settings('food_default_delivery_radius_km') ?: 5);
        $haversine = FoodGeo::haversineSql();

        return Cuisine::query()
            ->select('food_cuisines.*')
            ->selectRaw('COUNT(DISTINCT food_stores.id) as stores_count')
            ->join('food_store_cuisine', 'food_store_cuisine.food_cuisine_id', '=', 'food_cuisines.id')
            ->join('food_stores', 'food_stores.id', '=', 'food_store_cuisine.food_store_id')
            ->where('food_cuisines.active', true)
            ->where('food_stores.approve', true)
            ->where('food_stores.active', true)
            ->where('food_stores.is_open', true)
            ->whereNotNull('food_stores.latitude')
            ->whereNotNull('food_stores.longitude')
            ->whereRaw("{$haversine} <= COALESCE(food_stores.delivery_radius_km, ?)", [$lat, $lng, $lat, $defaultRadius])
            ->groupBy('food_cuisines.id')
            ->orderByDesc('stores_count')
            ->orderBy('food_cuisines.sort_order')
            ->limit($limit)
            ->get();
    }
}
