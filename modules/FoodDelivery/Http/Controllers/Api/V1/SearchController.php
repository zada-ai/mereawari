<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Services\LocationSessionService;
use Modules\FoodDelivery\Services\SearchService;
use Modules\FoodDelivery\Transformers\FoodCuisineTransformer;
use Modules\FoodDelivery\Transformers\FoodMenuItemTransformer;
use Modules\FoodDelivery\Transformers\FoodStoreTransformer;

/**
 * @group Food-Api-Search
 *
 * Customer search across restaurants, menu items, and cuisines near the delivery location.
 */
class SearchController extends Controller
{
    use FormatsFoodApiResponse;

    /**
     * SearchController constructor.
     *
     * @param LocationSessionService $locationSession
     * @param SearchService $searchService
     */
    public function __construct(
        private readonly LocationSessionService $locationSession,
        private readonly SearchService $searchService
    ) {}

    /**
     * Search restaurants, menu items, and cuisines for the saved location.
     *
     * @queryParam q string optional Search text. Max 120 chars. Example: pizza
     * @queryParam type string optional Filter: all|restaurant|item|cuisine. Example: all
     * @queryParam page integer optional Restaurant results page. Example: 1
     * @queryParam per_page integer optional Restaurant page size (1-50). Example: 15
     */
    public function __invoke(Request $request): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);

        $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', 'in:all,restaurant,item,cuisine'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:50'],
        ]);

        $results = $this->searchService->search([
            'q' => (string) $request->input('q', ''),
            'lat' => $location['lat'],
            'lng' => $location['lng'],
            'type' => $request->input('type', 'all'),
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 15),
        ]);

        $restaurants = $results['restaurants'];

        return $this->success([
            'restaurants' => fractal($restaurants->getCollection(), new FoodStoreTransformer)->toArray()['data'] ?? [],
            'menu_items' => fractal($results['menu_items'], new FoodMenuItemTransformer)->toArray()['data'] ?? [],
            'cuisines' => fractal($results['cuisines'], new FoodCuisineTransformer)->toArray()['data'] ?? [],
        ], [
            'restaurants' => $this->paginationMeta($restaurants),
        ]);
    }
}
