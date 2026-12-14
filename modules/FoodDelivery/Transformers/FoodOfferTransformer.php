<?php

namespace Modules\FoodDelivery\Transformers;

use App\Transformers\Transformer;
use Modules\FoodDelivery\Models\FoodStoreOffer;

/**
 * @group Food-Transformer-Offer
 *
 * Builds store offer / promo payload for the customer food API store detail.
 */
class FoodOfferTransformer extends Transformer
{
    /**
     * A Fractal transformer.
     *
     * @param  FoodStoreOffer  $offer
     * @return array
     */
    public function transform(FoodStoreOffer $offer): array
    {
        $offer->loadMissing('promoCode:id,code');

        return [
            'id' => $offer->id,
            'food_store_id' => $offer->food_store_id,
            'food_promo_code_id' => $offer->food_promo_code_id,
            'promo_code' => $offer->promoCode?->code,
            'title' => $offer->title,
            'description' => $offer->description,
            'discount_type' => $offer->discount_type,
            'discount_value' => (float) $offer->discount_value,
            'min_order_value' => $offer->min_order_value !== null ? (float) $offer->min_order_value : null,
            'starts_at' => optional($offer->starts_at)?->toIso8601String(),
            'ends_at' => optional($offer->ends_at)?->toIso8601String(),
        ];
    }
}
