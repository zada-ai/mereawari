<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the driver's phone said when they tapped "I've arrived", and whether it checked out.
 * Fees that depend on the driver having turned up (call-out fees) require arrival_verified.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courier_stops', 'arrival_verified')) {
            Schema::table('courier_stops', function (Blueprint $table) {
                $table->decimal('arrived_lat', 10, 7)->nullable();
                $table->decimal('arrived_lng', 10, 7)->nullable();
                $table->unsignedInteger('arrival_distance_m')->nullable();
                $table->boolean('arrival_verified')->default(false);
                // Why it was not verified: no_location | mocked | inaccurate | too_far. Null when verified.
                $table->string('arrival_check', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_stops', 'arrival_verified')) {
            Schema::table('courier_stops', fn (Blueprint $t) => $t->dropColumn(['arrived_lat', 'arrived_lng', 'arrival_distance_m', 'arrival_verified', 'arrival_check']));
        }
    }
};
