<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * On installs where food_delivery_vehicle_types pre-dated the migration that's supposed
 * to create it, that migration's Schema::hasTable() guard skipped creating the column
 * correctly, leaving an old `int unsigned` vehicle_type_id column with no foreign key —
 * incompatible with vehicle_types.id (uuid/char(36)). Any row stored against that column
 * can never have matched a real vehicle type (MySQL silently coerces the uuid to a
 * leading-digit-or-zero int on write), so there's no usable data to preserve.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_delivery_vehicle_types') || ! Schema::hasColumn('food_delivery_vehicle_types', 'vehicle_type_id')) {
            return;
        }

        $column = DB::selectOne(
            'SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            ['food_delivery_vehicle_types', 'vehicle_type_id']
        );

        if (! $column || strtolower($column->DATA_TYPE) === 'char') {
            // Already the correct uuid/char column (fresh installs get this from the
            // 2026_06_28_000008 migration) — nothing to fix.
            return;
        }

        DB::table('food_delivery_vehicle_types')->truncate();

        Schema::table('food_delivery_vehicle_types', function (Blueprint $table) {
            $table->dropColumn('vehicle_type_id');
        });

        Schema::table('food_delivery_vehicle_types', function (Blueprint $table) {
            $table->uuid('vehicle_type_id')->unique()->after('id');
            $table->foreign('vehicle_type_id')->references('id')->on('vehicle_types')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        // Irreversible on purpose — reverting to an int column would reintroduce the bug.
    }
};
