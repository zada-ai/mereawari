<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $settings = [
            [
                'name' => 'food_driver_search_radius_km',
                'field' => 'text',
                'category' => 'food_delivery_settings',
                'value' => '5',
                'option_value' => null,
                'group_name' => null,
            ],
        ];

        foreach ($settings as $setting) {
            $exists = DB::table('settings')->where('name', $setting['name'])->exists();
            if (! $exists) {
                DB::table('settings')->insert(array_merge($setting, [
                    'created_at' => now(),
                    'updated_at' => now(),
                ]));
            }
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('name', 'food_driver_search_radius_km')->delete();
    }
};
