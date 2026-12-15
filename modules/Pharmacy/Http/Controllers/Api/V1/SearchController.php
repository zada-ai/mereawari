<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Services\PharmacySearchService;
use Modules\Pharmacy\Services\LocationSessionService;

/**
 * @group Pharmacy-Api-Search
 *
 * Customer search across stores, products, and store tags near the delivery location.
 */
class SearchController extends Controller
{
    use FormatsPharmacyApiResponse;

    public function __construct(
        private readonly LocationSessionService $locationSession,
        private readonly PharmacySearchService $searchService
    ) {
    }

    /**
     * Search stores, products, and store tags for the saved location.
     *
     * @queryParam q string optional Search text. Max 120 chars. Example: rice
     * @queryParam type string optional Filter: all|store|product|tag. Example: all
     * @queryParam page integer optional Store results page. Example: 1
     * @queryParam per_page integer optional Store page size (1-50). Example: 15
     */
    public function __invoke(Request $request): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);

        $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'type' => ['nullable', 'in:all,store,product,tag'],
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

        $stores = $results['stores'];

        return $this->success([
            'stores' => $stores->getCollection()->map(fn ($store) => $this->transformStore($store))->values()->all(),
            'products' => $results['products']->map(fn ($product) => $this->transformProduct($product))->values()->all(),
            'tags' => $results['tags']->map(fn ($tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'image_url' => $tag->image_url,
            ])->values()->all(),
        ], [
            'stores' => $this->paginationMeta($stores),
        ]);
    }

    private function transformStore($store): array
    {
        return [
            'id' => $store->id,
            'name' => $store->name,
            'slug' => $store->slug,
            'logo_url' => $store->logo_url,
            'banner_url' => $store->banner_url,
            'description' => $store->description,
            'address' => $store->address,
            'latitude' => $store->latitude !== null ? (float) $store->latitude : null,
            'longitude' => $store->longitude !== null ? (float) $store->longitude : null,
            'rating' => $store->rating !== null ? (float) $store->rating : null,
            'distance_km' => $store->distance_km ?? null,
            'estimated_delivery_mins' => $store->estimated_delivery_mins ?? null,
            'is_open_now' => $store->is_open_now ?? null,
            'has_active_offers' => (bool) ($store->has_active_offers ?? false),
            'min_order_value' => $store->resolvedMinimumOrderValue(),
        ];
    }

    private function transformProduct($product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'image_url' => $product->image_url,
            'unit_of_measure' => $product->unit_of_measure,
            'unit_value' => (float) $product->unit_value,
            'price' => (float) $product->price,
            'effective_price' => (float) $product->effective_price,
            'store' => $product->store ? [
                'id' => $product->store->id,
                'name' => $product->store->name,
                'slug' => $product->store->slug,
            ] : null,
        ];
    }
}
