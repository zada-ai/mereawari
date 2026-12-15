<?php

namespace Modules\WhatsApp\Database\Seeders;

use App\Models\Setting;
use Illuminate\Database\Seeder;
use Modules\WhatsApp\Config\Settings as WhatsAppSettings;

class WhatsAppSettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach (WhatsAppSettings::definitions() as $name => $definition) {
            Setting::updateOrCreate(
                ['name' => $name],
                [
                    'category' => WhatsAppSettings::CATEGORY,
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
