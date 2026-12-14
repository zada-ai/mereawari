<?php

namespace Modules\FoodDelivery\Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Modules\FoodDelivery\Config\Settings as FoodSettings;

class FoodDeliverySettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (FoodSettings::definitions() as $name => $definition) {
            Setting::updateOrCreate(
                ['name' => $name],
                [
                    'category' => FoodSettings::CATEGORY,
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
