<?php

namespace Modules\FoodDelivery\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\FoodDelivery\Models\FoodBanner;
use Modules\FoodDelivery\Models\FoodPromoCode;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStoreOffer;

class FoodDeliveryUserWebDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (FoodBanner::query()->exists()) {
            return;
        }

        FoodBanner::insert([
            [
                'title' => 'Order food near you',
                'image' => null,
                'link_type' => 'search',
                'link_target' => null,
                'sort_order' => 1,
                'active' => true,
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addMonths(3),
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'title' => 'Top picks this week',
                'image' => null,
                'link_type' => 'external',
                'link_target' => '/food-delivery/restaurants?sort=popular',
                'sort_order' => 2,
                'active' => true,
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addMonths(3),
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        $stores = FoodStore::query()
            ->where('approve', true)
            ->where('active', true)
            ->limit(3)
            ->get();

        foreach ($stores as $index => $store) {
            $discountValue = 10 + ($index * 5);
            $code = 'WELCOME'.($index + 1).'S'.$store->id;

            $promo = FoodPromoCode::firstOrCreate(
                [
                    'code' => $code,
                    'store_id' => $store->id,
                ],
                [
                    'type' => 'percentage',
                    'value' => $discountValue,
                    'min_order_value' => 199,
                    'per_user_limit' => 1,
                    'discount_target' => 'order',
                    'starts_at' => now()->subDay(),
                    'ends_at' => now()->addMonth(),
                    'active' => true,
                ]
            );

            FoodStoreOffer::updateOrCreate(
                [
                    'food_store_id' => $store->id,
                    'title' => 'Welcome offer',
                ],
                [
                    'food_promo_code_id' => $promo->id,
                    'description' => 'Use code '.$promo->code.' on your order from this restaurant.',
                    'discount_type' => 'percentage',
                    'discount_value' => (float) $promo->value,
                    'min_order_value' => (float) $promo->min_order_value,
                    'starts_at' => now()->subDay(),
                    'ends_at' => now()->addMonth(),
                    'active' => true,
                ]
            );
        }
    }
}
