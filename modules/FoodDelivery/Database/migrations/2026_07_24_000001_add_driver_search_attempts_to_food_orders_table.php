<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('food_orders', 'driver_search_attempts')) {
                $table->unsignedInteger('driver_search_attempts')->default(0)->after('request_id');
            }
            if (! Schema::hasColumn('food_orders', 'driver_search_exhausted_at')) {
                $table->timestamp('driver_search_exhausted_at')->nullable()->after('driver_search_attempts');
            }
        });
    }

    public function down(): void
    {
        Schema::table('food_orders', function (Blueprint $table) {
            if (Schema::hasColumn('food_orders', 'driver_search_exhausted_at')) {
                $table->dropColumn('driver_search_exhausted_at');
            }
            if (Schema::hasColumn('food_orders', 'driver_search_attempts')) {
                $table->dropColumn('driver_search_attempts');
            }
        });
    }
};
