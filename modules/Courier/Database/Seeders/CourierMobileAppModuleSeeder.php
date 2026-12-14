<?php

namespace Modules\Courier\Database\Seeders;

use App\Models\Master\MobileAppSetting;
use Illuminate\Database\Seeder;

/**
 * Registers Courier in the shared "ride_modules" list (api/v1/common/ride_modules) that the
 * customer app uses to show/hide a service tile.
 */
class CourierMobileAppModuleSeeder extends Seeder
{
    public const TRANSPORT_TYPE = 'courier';

    public const SERVICE_TYPE = 'normal';

    public function run(): void
    {
        self::sync();
    }

    public static function sync(): void
    {
        MobileAppSetting::updateOrCreate(
            ['transport_type' => self::TRANSPORT_TYPE, 'service_type' => self::SERVICE_TYPE],
            [
                'name' => 'Courier',
                'order_by' => '14',
                'short_description' => 'Send parcels across the city',
                'description' => 'Send parcels to one or more addresses',
                'mobile_menu_icon' => 'courier.png',
                'active' => self::shouldBeActive() ? 1 : 0,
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
        return (int) get_settings('courier-delivery-addon') === 1
            && (int) get_settings('courier_show_on_user_app') === 1;
    }
}
