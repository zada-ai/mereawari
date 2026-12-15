<?php

namespace Modules\FoodDelivery\Transformers;

use App\Transformers\Transformer;
use Modules\FoodDelivery\Models\FoodBanner;

/**
 * @group Food-Transformer-Banner
 *
 * Builds banner card payload for the customer food API (home/browse).
 */
class FoodBannerTransformer extends Transformer
{
    /**
     * A Fractal transformer.
     *
     * @param  FoodBanner  $banner
     * @return array
     */
    public function transform(FoodBanner $banner): array
    {
        return [
            'id' => $banner->id,
            'title' => $banner->title,
            'image_url' => $banner->image_url,
            'link_type' => $banner->link_type,
            'link_target' => $banner->link_target,
            'sort_order' => (int) $banner->sort_order,
        ];
    }
}
