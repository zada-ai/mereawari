<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who cancelled a job: customer | dispatcher | system. Drivers are compensated differently when a
 * dispatcher pulls a job after they have already turned up, so this has to be recorded.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courier_orders', 'cancelled_by')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->string('cancelled_by', 20)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_orders', 'cancelled_by')) {
            Schema::table('courier_orders', fn (Blueprint $t) => $t->dropColumn('cancelled_by'));
        }
    }
};
