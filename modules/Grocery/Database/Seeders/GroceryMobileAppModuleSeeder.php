<?php

namespace Modules\Grocery\Database\Seeders;

use App\Models\Master\MobileAppSetting;
use Illuminate\Database\Seeder;

/**
 * Registers Grocery in the shared "ride_modules" list (api/v1/common/ride_modules)
 * that the Flutter apps use to show/hide a vertical's home-screen tile.
 */
class GroceryMobileAppModuleSeeder extends Seeder
{
    public const TRANSPORT_TYPE = 'grocery';

    public const SERVICE_TYPE = 'normal';

    public function run(): void
    {
        self::sync();
    }

    public static function sync(): void
    {
        $active = self::shouldBeActive();

        MobileAppSetting::updateOrCreate(
            ['transport_type' => self::TRANSPORT_TYPE, 'service_type' => self::SERVICE_TYPE],
            [
                'name' => 'Grocery',
                'order_by' => '13',
                'short_description' => 'Fresh groceries & daily essentials',
                'description' => 'Order groceries from nearby stores',
                'mobile_menu_icon' => 'grocery.png',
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
        return (int) get_settings('grocery-delivery-addon') === 1
            && (int) get_settings('grocery_show_on_user_app') === 1;
    }
}
