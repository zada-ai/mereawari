<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The COD handling fee charged on a job (goods cash x the rule's cod_fee_percent), kept apart from the
 * rest of `surcharge` (which can also hold a minimum-fare top-up). A failed COD drop-off gives its share back.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courier_orders', 'cod_fee')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->decimal('cod_fee', 10, 2)->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_orders', 'cod_fee')) {
            Schema::table('courier_orders', fn (Blueprint $t) => $t->dropColumn('cod_fee'));
        }
    }
};
