<?php

namespace Modules\FoodDelivery\Transformers;

use App\Transformers\Transformer;
use Modules\FoodDelivery\Models\Cuisine;

/**
 * @group Food-Transformer-Cuisine
 *
 * Builds cuisine list/card payload for the customer food API browse filters.
 */
class FoodCuisineTransformer extends Transformer
{
    /**
     * A Fractal transformer.
     *
     * @param  Cuisine  $cuisine
     * @return array
     */
    public function transform(Cuisine $cuisine): array
    {
        return [
            'id' => $cuisine->id,
            'name' => $cuisine->name,
            'image_url' => $cuisine->image_url,
            'sort_order' => (int) $cuisine->sort_order,
            'stores_count' => isset($cuisine->stores_count) ? (int) $cuisine->stores_count : null,
        ];
    }
}
