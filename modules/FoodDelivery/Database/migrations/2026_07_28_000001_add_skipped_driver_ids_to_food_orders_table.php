<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('food_orders', 'skipped_driver_ids')) {
                if (Schema::hasColumn('food_orders', 'driver_search_exhausted_at')) {
                    $table->json('skipped_driver_ids')->nullable()->after('driver_search_exhausted_at');
                } elseif (Schema::hasColumn('food_orders', 'driver_search_attempts')) {
                    $table->json('skipped_driver_ids')->nullable()->after('driver_search_attempts');
                } else {
                    $table->json('skipped_driver_ids')->nullable()->after('request_id');
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('food_orders', function (Blueprint $table) {
            if (Schema::hasColumn('food_orders', 'skipped_driver_ids')) {
                $table->dropColumn('skipped_driver_ids');
            }
        });
    }
};
