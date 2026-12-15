<?php

namespace Modules\Grocery\Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Modules\Grocery\Config\Settings as GrocerySettings;

class GrocerySettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (GrocerySettings::definitions() as $name => $definition) {
            Setting::updateOrCreate(
                ['name' => $name],
                [
                    'category' => GrocerySettings::CATEGORY,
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
