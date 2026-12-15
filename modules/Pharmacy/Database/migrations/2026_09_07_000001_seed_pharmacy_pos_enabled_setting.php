<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Modules\Pharmacy\Config\Settings as PharmacySettings;

return new class extends Migration
{
    public function up(): void
    {
        $definition = PharmacySettings::definitions()['pharmacy_pos_enabled'] ?? null;

        if (! $definition) {
            return;
        }

        Setting::updateOrCreate(
            ['name' => 'pharmacy_pos_enabled'],
            [
                'category' => PharmacySettings::CATEGORY,
                'value' => $definition['value'],
                'field' => $definition['field'],
                'option_value' => $definition['option_value'] ?? null,
                'group_name' => null,
            ]
        );

        Setting::clearSettingsCache();
    }

    public function down(): void
    {
        Setting::query()->where('name', 'pharmacy_pos_enabled')->delete();
        Setting::clearSettingsCache();
    }
};
