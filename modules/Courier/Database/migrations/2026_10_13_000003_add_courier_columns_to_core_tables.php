<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Links core requests/drivers to Courier, same pattern as the Pharmacy module.
 * dispatch_mode defaults to 'instant' so every existing vertical (taxi, food,
 * grocery, pharmacy) keeps today's popup behaviour untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('requests')) {
            Schema::table('requests', function (Blueprint $table) {
                if (! Schema::hasColumn('requests', 'dispatch_mode')) {
                    $table->string('dispatch_mode', 20)->default('instant')->index();
                }
                if (! Schema::hasColumn('requests', 'courier_order_id')) {
                    $table->uuid('courier_order_id')->nullable();
                    $table->foreign('courier_order_id')->references('id')->on('courier_orders')->nullOnDelete();
                }
            });
        }

        if (Schema::hasTable('drivers') && ! Schema::hasColumn('drivers', 'accepts_courier_delivery')) {
            Schema::table('drivers', function (Blueprint $table) {
                $table->boolean('accepts_courier_delivery')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('drivers') && Schema::hasColumn('drivers', 'accepts_courier_delivery')) {
            Schema::table('drivers', fn (Blueprint $t) => $t->dropColumn('accepts_courier_delivery'));
        }

        if (Schema::hasTable('requests')) {
            if (Schema::hasColumn('requests', 'courier_order_id')) {
                Schema::table('requests', function (Blueprint $table) {
                    $table->dropForeign(['courier_order_id']);
                    $table->dropColumn('courier_order_id');
                });
            }
            if (Schema::hasColumn('requests', 'dispatch_mode')) {
                Schema::table('requests', function (Blueprint $table) {
                    $table->dropIndex(['dispatch_mode']);
                    $table->dropColumn('dispatch_mode');
                });
            }
        }
    }
};
