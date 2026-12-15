<?php

use App\Models\Setting;
use Illuminate\Database\Migrations\Migration;
use Modules\Grocery\Config\Settings as GrocerySettings;

return new class extends Migration
{
    public function up(): void
    {
        $definition = GrocerySettings::definitions()['grocery_pos_enabled'] ?? null;

        if (! $definition) {
            return;
        }

        Setting::updateOrCreate(
            ['name' => 'grocery_pos_enabled'],
            [
                'category' => GrocerySettings::CATEGORY,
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
        Setting::query()->where('name', 'grocery_pos_enabled')->delete();
        Setting::clearSettingsCache();
    }
};
