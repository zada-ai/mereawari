<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Models\FoodBanner;
use Modules\FoodDelivery\Transformers\FoodBannerTransformer;

/**
 * @group Food-Api-Banners
 *
 * Active promotional banners for the customer food app.
 */
class BannerController extends Controller
{
    use FormatsFoodApiResponse;

    /**
     * List active food banners ordered by sort_order.
     */
    public function __invoke(): JsonResponse
    {
        $banners = FoodBanner::query()
            ->active()
            ->orderBy('sort_order')
            ->get();

        return $this->success(
            fractal($banners, new FoodBannerTransformer)->toArray()['data'] ?? []
        );
    }
}
