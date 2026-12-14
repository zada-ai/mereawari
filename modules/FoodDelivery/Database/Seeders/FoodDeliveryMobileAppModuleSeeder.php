<?php

namespace Modules\FoodDelivery\Database\Seeders;

use App\Models\Master\MobileAppSetting;
use Illuminate\Database\Seeder;

class FoodDeliveryMobileAppModuleSeeder extends Seeder
{
    public const TRANSPORT_TYPE = 'food';

    public const SERVICE_TYPE = 'normal';

    public function run(): void
    {
        self::sync();
    }

    public static function sync(): void
    {
        $active = self::shouldBeActive();

        MobileAppSetting::updateOrCreate(
            [
                'transport_type' => self::TRANSPORT_TYPE,
                'service_type' => self::SERVICE_TYPE,
            ],
            [
                'name' => 'Food Delivery',
                'order_by' => '12',
                'short_description' => 'Meals from nearby restaurants',
                'description' => 'Order food from nearby restaurants',
                'mobile_menu_icon' => 'food.png',
                'active' => $active ? 1 : 0,
            ]
        );
    }

    public static function remove(): void
    {
        MobileAppSetting::query()
            ->where('transport_type', self::TRANSPORT_TYPE)
            ->where('service_type', self::SERVICE_TYPE)
            ->delete();
    }

    public static function shouldBeActive(): bool
    {
        return (int) get_settings('food-delivery-addon') === 1
            && (int) get_settings('food_show_on_user_app') === 1;
    }
}
