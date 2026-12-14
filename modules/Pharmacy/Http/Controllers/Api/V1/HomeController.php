<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Models\PharmacyStoreTag;
use Modules\Pharmacy\Services\LocationSessionService;
use Modules\Pharmacy\Services\PharmacyHomeFeedService;
use Modules\Pharmacy\Services\StoreDiscoveryService;

/**
 * @group Pharmacy-Api-Home
 *
 * Customer home feed: nearby/top-rated stores for the saved location.
 */
class HomeController extends Controller
{
    use FormatsPharmacyApiResponse;

    public function __construct(
        private readonly LocationSessionService $locationSession,
        private readonly StoreDiscoveryService $storeDiscovery,
        private readonly PharmacyHomeFeedService $feed,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);

        $topRated = $this->storeDiscovery->topRated($location, 10);
        $userId = auth('sanctum')->id();

        $popularTags = PharmacyStoreTag::query()
            ->where('active', true)
            ->orderBy('sort_order')
            ->limit(10)
            ->get(['id', 'name', 'image'])
            ->map(fn (PharmacyStoreTag $tag) => [
                'id' => $tag->id,
                'name' => $tag->name,
                'image_url' => $tag->image_url,
            ])
            ->values()
            ->all();

        return $this->success([
            'location' => $location,
            'top_stores' => $topRated->map(fn ($store) => $this->transformStoreSummary($store))->values()->all(),
            'popular_tags' => $popularTags,
            // Product shelves. Signed-out visitors get the shared ones; reorder and recommendations need a customer.
            'popular_products' => $this->feedProducts(fn () => $this->feed->popular($location, 6)),
            'recommended_products' => $this->feedProducts(fn () => $this->feed->recommended($location, $userId, 6)),
            'reorder' => $userId === null ? null : $this->safely(fn () => $this->feed->reorder($location, $userId)),
            'health_needs' => $this->safely(fn () => $this->feed->healthNeeds($location, 8)) ?? [],
        ]);
    }

    /** A shelf failing must never take the home down: it is simply empty. */
    private function safely(callable $build): mixed
    {
        try {
            return $build();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('pharmacy home shelf failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** @return list<array<string, mixed>> */
    private function feedProducts(callable $build): array
    {
        $products = $this->safely($build);

        return $products === null ? [] : $products->map(fn ($p) => $this->transformFeedProduct($p))->values()->all();
    }

    private function transformFeedProduct($product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'generic_name' => $product->generic_name,
            'strength' => $product->strength,
            'pack_size' => $product->pack_size,
            'dosage_form' => $product->dosage_form,
            'image_url' => $product->image_url,
            'unit_of_measure' => $product->unit_of_measure,
            'unit_value' => (float) $product->unit_value,
            'price' => (float) $product->price,
            'discount_price' => $product->discount_price !== null ? (float) $product->discount_price : null,
            'effective_price' => (float) $product->effective_price,
            'in_stock' => (bool) $product->in_stock,
            'requires_prescription' => (bool) $product->requires_prescription,
            'store' => $product->store ? ['id' => $product->store->id, 'name' => $product->store->name, 'slug' => $product->store->slug] : null,
        ];
    }

    private function transformStoreSummary($store): array
    {
        return [
            'id' => $store->id,
            'name' => $store->name,
            'slug' => $store->slug,
            'logo_url' => $store->logo_url,
            'banner_url' => $store->banner_url,
            'rating' => $store->rating !== null ? (float) $store->rating : null,
            'distance_km' => $store->distance_km,
            'estimated_delivery_mins' => $store->estimated_delivery_mins,
            'is_open_now' => $store->is_open_now,
            'has_active_offers' => (bool) ($store->has_active_offers ?? false),
        ];
    }
}
