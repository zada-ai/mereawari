<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Modules\FoodDelivery\Database\Seeders\FoodDeliverySettingsSeeder;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        (new FoodDeliverySettingsSeeder)->run();
    }

    public function down(): void
    {
        // Settings removed by food-delivery:uninstall
    }
};
