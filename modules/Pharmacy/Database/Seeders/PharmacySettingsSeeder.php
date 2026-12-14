<?php

namespace Modules\Pharmacy\Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Modules\Pharmacy\Config\Settings as PharmacySettings;

class PharmacySettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (PharmacySettings::definitions() as $name => $definition) {
            Setting::updateOrCreate(
                ['name' => $name],
                [
                    'category' => PharmacySettings::CATEGORY,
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
