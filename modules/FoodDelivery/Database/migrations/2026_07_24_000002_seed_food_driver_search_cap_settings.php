<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $settings = [
            [
                'name' => 'food_driver_search_max_attempts',
                'field' => 'text',
                'category' => 'food_delivery_settings',
                'value' => '3',
                'option_value' => null,
                'group_name' => null,
            ],
            [
                'name' => 'food_no_driver_hold_minutes',
                'field' => 'text',
                'category' => 'food_delivery_settings',
                'value' => '30',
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
        DB::table('settings')->whereIn('name', [
            'food_driver_search_max_attempts',
            'food_no_driver_hold_minutes',
        ])->delete();
    }
};
