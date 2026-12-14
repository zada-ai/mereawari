<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Services\LocationSessionService;
use Modules\FoodDelivery\Services\MenuCatalogService;
use Modules\FoodDelivery\Services\StoreDiscoveryService;
use Modules\FoodDelivery\Transformers\FoodMenuCategoryTransformer;
use Modules\FoodDelivery\Transformers\FoodOfferTransformer;
use Modules\FoodDelivery\Transformers\FoodStoreTransformer;

/**
 * @group Food-Api-Stores
 *
 * Restaurant discovery, store detail, menu catalog, and offers for customers.
 */
class StoreController extends Controller
{
    use FormatsFoodApiResponse;

    /**
     * StoreController constructor.
     *
     * @param LocationSessionService $locationSession
     * @param StoreDiscoveryService $storeDiscovery
     * @param MenuCatalogService $menuCatalog
     */
    public function __construct(
        private readonly LocationSessionService $locationSession,
        private readonly StoreDiscoveryService $storeDiscovery,
        private readonly MenuCatalogService $menuCatalog
    ) {}

    /**
     * Paginated list of restaurants deliverable to the saved location.
     *
     * @queryParam page integer optional Page number. Example: 1
     * @queryParam per_page integer optional Page size. Example: 15
     * @queryParam cuisine_id integer[] optional Cuisine id(s); comma-separated string or array.
     * @queryParam min_rating number optional Minimum store rating.
     * @queryParam max_distance_km number optional Max distance in km.
     * @queryParam max_delivery_mins integer optional Max estimated delivery minutes.
     * @queryParam has_offers boolean optional When true, only stores with active offers.
     * @queryParam sort string optional Sort: distance|rating|delivery_time|popular. Example: distance
     */
    public function index(Request $request): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);

        $paginator = $this->storeDiscovery->paginate([
            'lat' => $location['lat'],
            'lng' => $location['lng'],
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 15),
            'cuisine_id' => $this->parseCuisineIds($request),
            'min_rating' => $request->input('min_rating'),
            'max_distance_km' => $request->input('max_distance_km'),
            'max_delivery_mins' => $request->input('max_delivery_mins'),
            'has_offers' => $request->boolean('has_offers'),
            'sort' => $request->input('sort', 'distance'),
        ]);

        $data = fractal($paginator->getCollection(), new FoodStoreTransformer)->toArray()['data'] ?? [];

        return $this->success($data, $this->paginationMeta($paginator));
    }

    /**
     * Return a single restaurant if visible for the customer's location.
     *
     * @urlParam id integer required Store id.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);
        $store = $this->storeDiscovery->findVisible($id, $location);

        if (! $store) {
            return response()->json([
                'success' => false,
                'message' => 'Restaurant not found or not available for delivery to your location.',
            ], 404);
        }

        $storeData = fractal($store, new FoodStoreTransformer)->toArray()['data'] ?? [];

        return $this->success($storeData);
    }

    /**
     * Return store menu categories (with items) and offers for a restaurant.
     *
     * @urlParam id integer required Store id.
     */
    public function menu(Request $request, int $id): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);
        $catalog = $this->menuCatalog->getStoreMenu($id, $location);

        if (! $catalog) {
            return response()->json([
                'success' => false,
                'message' => 'Menu not available for this restaurant.',
            ], 404);
        }

        return $this->success([
            'store' => fractal($catalog['store'], new FoodStoreTransformer)->toArray()['data'] ?? null,
            'categories' => fractal($catalog['categories'], new FoodMenuCategoryTransformer)
                ->parseIncludes(['items'])
                ->toArray()['data'] ?? [],
            'offers' => fractal($catalog['offers'], new FoodOfferTransformer)->toArray()['data'] ?? [],
        ]);
    }

    /**
     * List active offers for a restaurant visible at the customer's location.
     *
     * @urlParam id integer required Store id.
     */
    public function offers(Request $request, int $id): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);
        $offers = $this->menuCatalog->getStoreOffers($id, $location);

        if ($offers === null) {
            return response()->json([
                'success' => false,
                'message' => 'Offers not available for this restaurant.',
            ], 404);
        }

        return $this->success(
            fractal($offers, new FoodOfferTransformer)->toArray()['data'] ?? []
        );
    }

    /**
     * Normalize cuisine_id query input (comma-separated string or array) to int ids.
     *
     * @return list<int>
     */
    private function parseCuisineIds(Request $request): array
    {
        $raw = $request->input('cuisine_id', []);

        if (is_string($raw)) {
            $raw = array_filter(explode(',', $raw));
        }

        return array_values(array_map('intval', (array) $raw));
    }
}
