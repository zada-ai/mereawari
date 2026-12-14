<?php

namespace Modules\Pharmacy\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Pharmacy\Http\Controllers\Api\Concerns\FormatsPharmacyApiResponse;
use Modules\Pharmacy\Models\PharmacyBanner;

/**
 * @group Pharmacy-Api-Banners
 *
 * Active promotional banners for the customer pharmacy app.
 */
class BannerController extends Controller
{
    use FormatsPharmacyApiResponse;

    /**
     * List active pharmacy banners ordered by sort_order.
     */
    public function __invoke(): JsonResponse
    {
        $banners = PharmacyBanner::query()
            ->active()
            ->orderBy('sort_order')
            ->get()
            ->map(fn (PharmacyBanner $banner) => [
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
