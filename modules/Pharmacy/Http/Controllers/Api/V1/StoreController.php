<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Services\PharmacyCatalogService;
use Modules\Pharmacy\Services\LocationSessionService;
use Modules\Pharmacy\Services\StoreDiscoveryService;

/**
 * @group Pharmacy-Api-Stores
 *
 * Store discovery, store detail, and catalog for customers.
 */
class StoreController extends Controller
{
    use FormatsPharmacyApiResponse;

    public function __construct(
        private readonly LocationSessionService $locationSession,
        private readonly StoreDiscoveryService $storeDiscovery,
        private readonly PharmacyCatalogService $catalog,
    ) {
    }

    /**
     * @queryParam page integer optional Page number. Example: 1
     * @queryParam per_page integer optional Page size. Example: 15
     * @queryParam min_rating number optional Minimum store rating.
     * @queryParam max_distance_km number optional Max distance in km.
     * @queryParam tag_id integer optional Filter to stores tagged with this store tag id.
     * @queryParam sort string optional Sort: distance|rating|popular. Example: distance
     */
    public function index(Request $request): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);

        $paginator = $this->storeDiscovery->paginate([
            'lat' => $location['lat'],
            'lng' => $location['lng'],
            'page' => $request->integer('page', 1),
            'per_page' => $request->integer('per_page', 15),
            'min_rating' => $request->input('min_rating'),
            'max_distance_km' => $request->input('max_distance_km'),
            'tag_id' => $request->input('tag_id'),
            'sort' => $request->input('sort', 'distance'),
        ]);

        $data = $paginator->getCollection()->map(fn ($store) => $this->transformStore($store))->values()->all();

        return $this->success($data, $this->paginationMeta($paginator));
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);
        $store = $this->storeDiscovery->findVisible($id, $location);

        if (! $store) {
            return response()->json(['success' => false, 'message' => 'Store not found or not available for delivery to your location.'], 404);
        }

        return $this->success($this->transformStore($store));
    }

    public function catalog(Request $request, int $id): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);
        $catalog = $this->catalog->getStoreCatalog($id, $location);

        if (! $catalog) {
            return response()->json(['success' => false, 'message' => 'Catalog not available for this store.'], 404);
        }

        return $this->success([
            'store' => $this->transformStore($catalog['store']),
            'categories' => $catalog['categories']->map(fn ($category) => [
                'id' => $category->id,
                'name' => $category->name,
                'image_url' => $category->image_url,
                'products' => $category->products->map(fn ($product) => $this->transformProduct($product))->values()->all(),
            ])->values()->all(),
            'offers' => $catalog['offers']->map(fn ($offer) => $this->transformOffer($offer))->values()->all(),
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

    private function transformOffer($offer): array
    {
        return [
            'id' => $offer->id,
            'pharmacy_store_id' => $offer->pharmacy_store_id,
            'pharmacy_promo_code_id' => $offer->pharmacy_promo_code_id,
            'promo_code' => $offer->promoCode?->code,
            'title' => $offer->title,
            'description' => $offer->description,
            'discount_type' => $offer->discount_type,
            'discount_value' => (float) $offer->discount_value,
            'min_order_value' => $offer->min_order_value !== null ? (float) $offer->min_order_value : null,
            'starts_at' => $offer->starts_at?->toIso8601String(),
            'ends_at' => $offer->ends_at?->toIso8601String(),
        ];
    }

    private function transformProduct($product): array
    {
        return [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'description' => $product->description,
            'image_url' => $product->image_url,
            'unit_of_measure' => $product->unit_of_measure,
            'unit_value' => (float) $product->unit_value,
            'price' => (float) $product->price,
            'discount_price' => $product->discount_price !== null ? (float) $product->discount_price : null,
            'effective_price' => (float) $product->effective_price,
            'in_stock' => (bool) $product->in_stock,
            'requires_prescription' => (bool) $product->requires_prescription,
            'attributes' => $product->productAttributes->map(fn ($attr) => [
                'name' => $attr->attribute_name,
                'value' => $attr->attribute_value,
            ])->values()->all(),
        ];
    }
}
