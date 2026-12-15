<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * pharmacy_stores.service_location_id/zone_id were created as unsignedInteger by
 * mistake — service_locations.id and zones.id are UUID primary keys (Food's own
 * store table used uuid() correctly). This left every store-create attempt either
 * failing outright (strict SQL mode) or silently truncating the location/zone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pharmacy_stores') || ! $this->isIntegerColumn('pharmacy_stores', 'service_location_id')) {
            return;
        }

        // Any existing value in these columns is already garbage (an int can't be a
        // real service_locations/zones UUID), so clear it before widening the column
        // and adding the FK below.
        DB::table('pharmacy_stores')->whereNotNull('service_location_id')->update(['service_location_id' => null]);
        DB::table('pharmacy_stores')->whereNotNull('zone_id')->update(['zone_id' => null]);

        DB::statement('ALTER TABLE pharmacy_stores MODIFY service_location_id CHAR(36) NULL');
        DB::statement('ALTER TABLE pharmacy_stores MODIFY zone_id CHAR(36) NULL');

        Schema::table('pharmacy_stores', function ($table) {
            $table->foreign('service_location_id')->references('id')->on('service_locations')->nullOnDelete();
            $table->foreign('zone_id')->references('id')->on('zones')->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('pharmacy_stores') || $this->isIntegerColumn('pharmacy_stores', 'service_location_id')) {
            return;
        }

        Schema::table('pharmacy_stores', function ($table) {
            $table->dropForeign(['service_location_id']);
            $table->dropForeign(['zone_id']);
        });

        DB::statement('ALTER TABLE pharmacy_stores MODIFY service_location_id INT UNSIGNED NULL');
        DB::statement('ALTER TABLE pharmacy_stores MODIFY zone_id INT UNSIGNED NULL');
    }

    private function isIntegerColumn(string $table, string $column): bool
    {
        $row = DB::selectOne(
            'SELECT DATA_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );

        return $row && in_array(strtolower($row->DATA_TYPE), ['int', 'integer'], true);
    }
};
