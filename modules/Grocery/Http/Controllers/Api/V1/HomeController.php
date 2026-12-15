<?php

namespace Modules\Grocery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Models\GroceryStoreTag;
use Modules\Grocery\Services\GroceryHomeFeedService;
use Modules\Grocery\Services\LocationSessionService;
use Modules\Grocery\Services\StoreDiscoveryService;

/**
 * @group Grocery-Api-Home
 *
 * Customer home feed: nearby/top-rated stores for the saved location.
 */
class HomeController extends Controller
{
    use FormatsGroceryApiResponse;

    public function __construct(
        private readonly LocationSessionService $locationSession,
        private readonly StoreDiscoveryService $storeDiscovery,
        private readonly GroceryHomeFeedService $feed,
    ) {
    }

    public function __invoke(Request $request): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);

        $topRated = $this->storeDiscovery->topRated($location, 10);
        $userId = auth('sanctum')->id();

        $popularTags = GroceryStoreTag::query()
            ->where('active', true)
            ->orderBy('sort_order')
            ->limit(10)
            ->get(['id', 'name', 'image'])
            ->map(fn (GroceryStoreTag $tag) => [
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
            // Product shelves. Each is empty when it has nothing real to show; a failing one never breaks the home.
            'deals_of_the_day' => [
                'ends_at' => $this->feed->dealsEndAt()->toIso8601String(),
                'products' => $this->feedProducts(fn () => $this->feed->deals($location, 6)),
            ],
            'fresh_picks' => $this->feedProducts(fn () => $this->feed->freshPicks($location, 6)),
            'daily_essentials' => $this->feedProducts(fn () => $this->feed->dailyEssentials($location, 6)),
            'buy_again' => $userId === null ? [] : $this->buyAgain($location, $userId),
        ]);
    }

    /** A shelf failing must never take the home down: it is simply empty. */
    private function safely(callable $build): mixed
    {
        try {
            return $build();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('grocery home shelf failed', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** @return list<array<string, mixed>> */
    private function feedProducts(callable $build): array
    {
        $products = $this->safely($build);

        return $products === null ? [] : $products->map(fn ($p) => $this->transformFeedProduct($p))->values()->all();
    }

    /** @return list<array<string, mixed>> */
    private function buyAgain(array $location, int $userId): array
    {
        $rows = $this->safely(fn () => $this->feed->buyAgain($location, $userId, 8));

        return $rows === null ? [] : $rows->map(fn ($r) => $this->transformFeedProduct($r['product']) + ['bought_days_ago' => $r['days_ago']])->values()->all();
    }

    private function transformFeedProduct($product): array
    {
        return [
            'id' => $product->id,
            'name' => $product->name,
            'image_url' => $product->image_url,
            'unit_of_measure' => $product->unit_of_measure,
            'unit_value' => (float) $product->unit_value,
            'price' => (float) $product->price,
            'discount_price' => $product->discount_price !== null ? (float) $product->discount_price : null,
            'effective_price' => (float) $product->effective_price,
            'in_stock' => (bool) $product->in_stock,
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
