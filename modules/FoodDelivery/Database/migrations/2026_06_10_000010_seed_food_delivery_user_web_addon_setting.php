<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $exists = DB::table('settings')->where('name', 'food-delivery-user-web-addon')->exists();

        if ($exists) {
            return;
        }

        DB::table('settings')->insert([
            'name' => 'food-delivery-user-web-addon',
            'category' => 'food_delivery_settings',
            'value' => '0',
            'field' => 'select',
            'option_value' => '{"yes":1,"no":0}',
            'group_name' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        DB::table('settings')->where('name', 'food-delivery-user-web-addon')->delete();
    }
};
