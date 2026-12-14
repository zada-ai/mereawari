<?php

namespace Modules\FoodDelivery\Transformers;

use App\Transformers\Transformer;
use Modules\FoodDelivery\Models\MenuCategory;

/**
 * @group Food-Transformer-Menu-Category
 *
 * Builds menu category payload for the customer food API store menu; optionally includes items.
 */
class FoodMenuCategoryTransformer extends Transformer
{
    /**
     * Resources that can be included by default.
     *
     * @var array
     */
    protected array $defaultIncludes = ['items'];

    /**
     * A Fractal transformer.
     *
     * @param  MenuCategory  $category
     * @return array
     */
    public function transform(MenuCategory $category): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'sort_order' => (int) $category->sort_order,
        ];
    }

    /**
     * Include menu items for this category when the relation is loaded.
     *
     * @param  MenuCategory  $category
     * @return \League\Fractal\Resource\Collection|\League\Fractal\Resource\NullResource
     */
    public function includeItems(MenuCategory $category)
    {
        if (! $category->relationLoaded('items')) {
            return $this->null();
        }

        return $this->collection($category->items, new FoodMenuItemTransformer);
    }
}
