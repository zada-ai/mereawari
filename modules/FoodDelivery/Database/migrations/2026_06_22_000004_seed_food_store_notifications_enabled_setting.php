<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Modules\FoodDelivery\Config\Settings as FoodSettings;

return new class extends Migration
{
    public function up(): void
    {
        $definition = FoodSettings::definitions()['food_store_notifications_enabled'] ?? null;

        if (! $definition) {
            return;
        }

        Setting::updateOrCreate(
            ['name' => 'food_store_notifications_enabled'],
            [
                'category' => FoodSettings::CATEGORY,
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
        Setting::query()->where('name', 'food_store_notifications_enabled')->delete();
        Setting::clearSettingsCache();
    }
};
