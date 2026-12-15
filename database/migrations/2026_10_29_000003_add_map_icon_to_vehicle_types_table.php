<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** A top-view image per vehicle type for the map markers (optional; the apps draw their own when it is empty). */
    public function up(): void
    {
        if (Schema::hasTable('vehicle_types') && ! Schema::hasColumn('vehicle_types', 'map_icon')) {
            Schema::table('vehicle_types', function (Blueprint $table) {
                $table->string('map_icon')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('vehicle_types', 'map_icon')) {
            Schema::table('vehicle_types', function (Blueprint $table) {
                $table->dropColumn('map_icon');
            });
        }
    }
};
