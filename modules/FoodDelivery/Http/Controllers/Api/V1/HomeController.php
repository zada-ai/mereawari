<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Services\FoodHomeFeedService;
use Modules\FoodDelivery\Services\HomePageService;
use Modules\FoodDelivery\Services\LocationSessionService;
use Modules\FoodDelivery\Transformers\FoodBannerTransformer;
use Modules\FoodDelivery\Transformers\FoodCuisineTransformer;
use Modules\FoodDelivery\Transformers\FoodStoreTransformer;

/**
 * @group Food-Api-Home
 *
 * Customer home feed: banners, restaurants, and popular cuisines for the saved location.
 */
class HomeController extends Controller
{
    use FormatsFoodApiResponse;

    /**
     * HomeController constructor.
     *
     * @param LocationSessionService $locationSession
     * @param HomePageService $homePageService
     */
    public function __construct(
        private readonly LocationSessionService $locationSession,
        private readonly HomePageService $homePageService,
        private readonly FoodHomeFeedService $feed
    ) {}

    /**
     * Return the home-page payload for the customer's delivery location.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $location = $this->locationSession->requireLocation($request);
        $payload = $this->homePageService->build($location);

        return $this->success([
            'location' => $payload['location'],
            'banners' => fractal($payload['banners'], new FoodBannerTransformer)->toArray()['data'] ?? [],
            'top_restaurants' => fractal($payload['top_restaurants'], new FoodStoreTransformer)->toArray()['data'] ?? [],
            'popular_restaurants' => fractal($payload['popular_restaurants'], new FoodStoreTransformer)->toArray()['data'] ?? [],
            'popular_cuisines' => fractal($payload['popular_cuisines'], new FoodCuisineTransformer)->toArray()['data'] ?? [],
            // Dish shelves; each is optional (empty when there is nothing to show) so the app hides its heading.
            'quick_bites' => $this->feed->quickBites($location)->map(fn ($m) => $this->feed->present($m))->all(),
            'deals' => $this->feed->deals($location)->map(fn ($m) => $this->feed->present($m))->all(),
            'sweet_tooth' => $this->feed->sweetTooth($location)->map(fn ($m) => $this->feed->present($m))->all(),
            'order_again' => ($user = $request->user('sanctum'))
                ? $this->feed->orderAgain($location, (int) $user->id)->map(fn ($r) => $this->feed->presentOrderAgain($r))->all()
                : [],
        ]);
    }
}
