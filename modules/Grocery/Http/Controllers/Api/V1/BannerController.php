<?php

namespace Modules\Grocery\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Models\GroceryBanner;

/**
 * @group Grocery-Api-Banners
 *
 * Active promotional banners for the customer grocery app.
 */
class BannerController extends Controller
{
    use FormatsGroceryApiResponse;

    /**
     * List active grocery banners ordered by sort_order.
     */
    public function __invoke(): JsonResponse
    {
        $banners = GroceryBanner::query()
            ->active()
            ->orderBy('sort_order')
            ->get()
            ->map(fn (GroceryBanner $banner) => [
                'id' => $banner->id,
                'title' => $banner->title,
                'image_url' => $banner->image_url,
                'link_type' => $banner->link_type,
                'link_target' => $banner->link_target,
                'sort_order' => (int) $banner->sort_order,
            ])
            ->values()
            ->all();

        return $this->success($banners);
    }
}
