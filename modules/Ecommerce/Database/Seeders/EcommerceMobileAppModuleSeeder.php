<?php

namespace Modules\Ecommerce\Database\Seeders;

use App\Models\Master\MobileAppSetting;
use Illuminate\Database\Seeder;

/**
 * Registers Ecommerce in the shared "ride_modules" list (api/v1/common/ride_modules)
 * that the Flutter apps use to show/hide a vertical's home-screen tile.
 */
class EcommerceMobileAppModuleSeeder extends Seeder
{
    public const TRANSPORT_TYPE = 'ecommerce';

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
                'name' => 'Ecommerce',
                'order_by' => '15',
                'short_description' => 'Shop from local sellers',
                'description' => 'Shop products from local sellers',
                'mobile_menu_icon' => 'ecommerce.png',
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
        return (int) get_settings('ecommerce-addon') === 1
            && (int) get_settings('ecommerce_show_on_user_app') === 1;
    }
}
