<?php

namespace Modules\Ecommerce\Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Modules\Ecommerce\Config\Settings as EcommerceSettings;

class EcommerceSettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (EcommerceSettings::definitions() as $name => $definition) {
            Setting::updateOrCreate(
                ['name' => $name],
                [
                    'category' => EcommerceSettings::CATEGORY,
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
