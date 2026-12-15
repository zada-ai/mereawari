<?php

namespace Modules\FoodDelivery\Transformers;

use App\Transformers\Transformer;
use Modules\FoodDelivery\Models\FoodStore;

/**
 * @group Food-Transformer-Store
 *
 * Builds store card / list payload for the customer food API (browse, search, detail).
 */
class FoodStoreTransformer extends Transformer
{
    /**
     * A Fractal transformer.
     *
     * @param  FoodStore  $store
     * @return array
     */
    public function transform(FoodStore $store): array
    {
        return [
            'id' => $store->id,
            'name' => $store->name,
            'slug' => $store->slug,
            'description' => $store->description,
            'logo_url' => $store->logo_url,
            'banner_url' => $store->banner_url,
            'address' => $store->address,
            'city' => $store->city,
            'latitude' => $store->latitude,
            'longitude' => $store->longitude,
            'rating' => (float) $store->rating,
            'rating_count' => (int) ($store->rating_count ?? 0),
            'is_veg_only' => (bool) $store->is_veg_only,
            'preparation_time_mins' => (int) $store->preparation_time_mins,
            'minimum_order_value' => $store->minimum_order_value !== null ? (float) $store->minimum_order_value : null,
            'distance_km' => $store->distance_km !== null ? (float) $store->distance_km : null,
            'estimated_delivery_mins' => $store->estimated_delivery_mins !== null ? (int) $store->estimated_delivery_mins : null,
            'has_active_offers' => (bool) ($store->has_active_offers ?? ($store->relationLoaded('activeOffers') && $store->activeOffers->isNotEmpty())),
            'is_open_now' => $store->is_open_now ?? null,
            'cuisines' => $store->relationLoaded('cuisines')
                ? $store->cuisines->map(fn ($cuisine) => [
                    'id' => $cuisine->id,
                    'name' => $cuisine->name,
                    'image_url' => $cuisine->image_url,
                ])->values()->all()
                : [],
        ];
    }
}
