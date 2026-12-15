<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What a customer was charged for cancelling after a driver had taken the job (kept out of their refund). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courier_orders', 'cancellation_fee')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->decimal('cancellation_fee', 10, 2)->default(0);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_orders', 'cancellation_fee')) {
            Schema::table('courier_orders', fn (Blueprint $t) => $t->dropColumn('cancellation_fee'));
        }
    }
};
