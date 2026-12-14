<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\FoodDelivery\Config\Settings as FoodSettings;

return new class extends Migration
{
    public function up(): void
    {
        $keys = [
            'food_cancel_free_seconds',
            'food_cancel_soft_after_accept_seconds',
            'food_cancel_driver_comp_assigned',
            'food_cancel_driver_comp_arrived',
            'food_cancel_v2_enabled',
        ];

        foreach ($keys as $name) {
            $definition = FoodSettings::definitions()[$name] ?? null;
            if (! $definition) {
                continue;
            }

            $exists = DB::table('settings')->where('name', $name)->exists();
            if ($exists) {
                continue;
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
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('name', [
            'food_cancel_free_seconds',
            'food_cancel_soft_after_accept_seconds',
            'food_cancel_driver_comp_assigned',
            'food_cancel_driver_comp_arrived',
            'food_cancel_v2_enabled',
        ])->delete();
    }
};
