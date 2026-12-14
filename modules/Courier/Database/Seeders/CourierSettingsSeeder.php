<?php

namespace Modules\Courier\Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Modules\Courier\Config\Settings as CourierSettings;

class CourierSettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (CourierSettings::definitions() as $name => $definition) {
            // Never overwrite a value the admin already changed.
            Setting::firstOrCreate(
                ['name' => $name],
                [
                    'category' => CourierSettings::CATEGORY,
                    'value' => $definition['value'],
                    'field' => $definition['field'],
                    'option_value' => $definition['option_value'] ?? null,
                    'group_name' => null,
                ]
            );
        }

        Setting::clearSettingsCache();
    }
}
