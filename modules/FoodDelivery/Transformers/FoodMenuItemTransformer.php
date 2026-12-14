<?php

namespace Modules\FoodDelivery\Transformers;

use App\Transformers\Transformer;
use Modules\FoodDelivery\Models\MenuItem;

/**
 * @group Food-Transformer-Menu-Item
 *
 * Builds menu item payload (price, variants, addons) for the customer food API.
 */
class FoodMenuItemTransformer extends Transformer
{
    /**
     * A Fractal transformer.
     *
     * @param  MenuItem  $item
     * @return array
     */
    public function transform(MenuItem $item): array
    {
        return [
            'id' => $item->id,
            'food_menu_category_id' => $item->food_menu_category_id,
            'name' => $item->name,
            'description' => $item->description,
            'image_url' => $item->image_url,
            'base_price' => (float) $item->base_price,
            'discount' => $item->discount !== null ? (float) $item->discount : null,
            'discount_type' => $item->discount_type,
            'food_type' => $item->food_type,
            'has_variants' => (bool) $item->has_variants,
            'preparation_time_mins' => $item->preparation_time_mins,
            'variant_groups' => $item->relationLoaded('variantGroups')
                ? $item->variantGroups->map(fn ($group) => [
                    'id' => $group->id,
                    'name' => $group->name,
                    'is_required' => (bool) $group->is_required,
                    'options' => $group->relationLoaded('options')
                        ? $group->options->map(fn ($option) => [
                            'id' => $option->id,
                            'name' => $option->name,
                            'price' => (float) $option->price,
                            'is_default' => (bool) $option->is_default,
                        ])->values()->all()
                        : [],
                ])->values()->all()
                : [],
            'addons' => $item->relationLoaded('addons')
                ? $item->addons->map(fn ($addon) => [
                    'id' => $addon->id,
                    'name' => $addon->name,
                    'price' => (float) $addon->price,
                    'food_type' => $addon->food_type,
                    'max_quantity' => (int) $addon->max_quantity,
                ])->values()->all()
                : [],
            'store' => $item->relationLoaded('store') && $item->store
                ? [
                    'id' => $item->store->id,
                    'name' => $item->store->name,
                    'slug' => $item->store->slug,
                    'logo_url' => $item->store->logo_url,
                    'rating' => (float) $item->store->rating,
                ]
                : null,
        ];
    }
}
