<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Modules\FoodDelivery\Config\Settings;

return new class extends Migration
{
    public function up(): void
    {
        $keys = [
            'food_delivery_fee_platform_share' => '20',
            'food_delivery_fee_driver_share' => '80',
        ];

        foreach ($keys as $name => $value) {
            if (DB::table('settings')->where('name', $name)->exists()) {
                continue;
            }

            $definition = Settings::definitions()[$name] ?? ['field' => 'text', 'value' => $value];

            DB::table('settings')->insert([
                'name' => $name,
                'field' => $definition['field'],
                'category' => Settings::CATEGORY,
                'value' => $definition['value'] ?? $value,
                'option_value' => $definition['option_value'] ?? null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('name', [
            'food_delivery_fee_platform_share',
            'food_delivery_fee_driver_share',
        ])->delete();
    }
};
