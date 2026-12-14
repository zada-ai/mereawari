<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A courier job can be created on behalf of another module (marketplace orders): `source_type` / `source_id`
 * say which record it serves and `leg` which job of that record it is (`forward`, `return`). The unique key
 * means a source can never end up with two jobs for the same leg, even under concurrent requests.
 * `pool_window_minutes` lets a source choose how long its job is offered before it expires.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courier_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('courier_orders', 'source_type')) {
                $table->string('source_type', 40)->nullable();
                $table->string('source_id', 64)->nullable();
                $table->string('leg', 16)->nullable();
                $table->unsignedSmallInteger('pool_window_minutes')->nullable();
                $table->unique(['source_type', 'source_id', 'leg'], 'courier_orders_source_uq');
                $table->index(['source_type', 'status'], 'courier_orders_source_status_idx');
            }
        });
    }

    public function down(): void
    {
        Schema::table('courier_orders', function (Blueprint $table) {
            if (Schema::hasColumn('courier_orders', 'source_type')) {
                $table->dropUnique('courier_orders_source_uq');
                $table->dropIndex('courier_orders_source_status_idx');
                $table->dropColumn(['source_type', 'source_id', 'leg', 'pool_window_minutes']);
            }
        });
    }
};
