<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * ZONEWISE: zone_id column (NULL = all zones / default) on settings and on the
 * zone-wise modules. Only adds nullable columns, existing rows stay global.
 */
return new class extends Migration
{
    private array $tables = [
        'settings', 'third_party_settings',
        'promo', 'banner_images', 'notifications', 'package_types', 'subscriptions', 'agents',
    ];

    public function up(): void
    {
        foreach ($this->tables as $t) {
            if (Schema::hasTable($t) && !Schema::hasColumn($t, 'zone_id')) {
                Schema::table($t, function (Blueprint $table) {
                    $table->char('zone_id', 36)->nullable()->index();
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $t) {
            if (Schema::hasTable($t) && Schema::hasColumn($t, 'zone_id')) {
                if (in_array($t, ['settings', 'third_party_settings'], true)) {
                    // zone copies would otherwise turn into duplicate global keys
                    \Illuminate\Support\Facades\DB::table($t)->whereNotNull('zone_id')->delete();
                }
                Schema::table($t, function (Blueprint $table) {
                    $table->dropIndex([ 'zone_id' ]);
                    $table->dropColumn('zone_id');
                });
            }
        }
    }
};
