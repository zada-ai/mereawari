<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Models\Cuisine;
use Modules\FoodDelivery\Services\LocationSessionService;
use Modules\FoodDelivery\Support\FoodGeo;
use Modules\FoodDelivery\Transformers\FoodCuisineTransformer;

/**
 * @group Food-Api-Cuisines
 *
 * Cuisines available from open restaurants near the customer's delivery location.
 */
class CuisineController extends Controller
{
    use FormatsFoodApiResponse;

    /**
     * CuisineController constructor.
     *
     * @param LocationSessionService $locationSession
     */
    public function __construct(
        private readonly LocationSessionService $locationSession
    ) {}

    /**
     * List active cuisines with nearby open restaurants, ranked by store count.
     */
    public function index(Request $request): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);
        $lat = (float) $location['lat'];
        $lng = (float) $location['lng'];
        $defaultRadius = (float) (get_settings('food_default_delivery_radius_km') ?: 5);
        $haversine = FoodGeo::haversineSql();

        $cuisines = Cuisine::query()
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
            ->get();

        return $this->success(
            fractal($cuisines, new FoodCuisineTransformer)->toArray()['data'] ?? []
        );
    }
}
