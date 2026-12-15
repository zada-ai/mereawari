<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What the driver was paid for turning up to a job that then failed (0 = none). Kept for audit. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courier_orders', 'callout_fee')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->decimal('callout_fee', 12, 2)->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_orders', 'callout_fee')) {
            Schema::table('courier_orders', fn (Blueprint $t) => $t->dropColumn('callout_fee'));
        }
    }
};
