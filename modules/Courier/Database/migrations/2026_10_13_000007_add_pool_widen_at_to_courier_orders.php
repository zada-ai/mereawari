<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** When an unclaimed pool job next reaches further out (null = at its maximum radius / widening off). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courier_orders', 'pool_widen_at')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->timestamp('pool_widen_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_orders', 'pool_widen_at')) {
            Schema::table('courier_orders', fn (Blueprint $t) => $t->dropColumn('pool_widen_at'));
        }
    }
};
