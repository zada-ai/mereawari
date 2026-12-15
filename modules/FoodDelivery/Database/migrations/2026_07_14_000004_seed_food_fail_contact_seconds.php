<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\FoodDelivery\Config\Settings as FoodSettings;

return new class extends Migration
{
    public function up(): void
    {
        $name = 'food_fail_contact_seconds';
        $definition = FoodSettings::definitions()[$name] ?? null;
        if (! $definition) {
            return;
        }

        if (DB::table('settings')->where('name', $name)->exists()) {
            return;
        }

        DB::table('settings')->insert([
            'name' => $name,
            'category' => FoodSettings::CATEGORY,
            'value' => $definition['value'],
            'field' => $definition['field'],
            'option_value' => $definition['option_value'] ?? null,
            'group_name' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        DB::table('settings')->where('name', 'food_fail_contact_seconds')->delete();
    }
};
