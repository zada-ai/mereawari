<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('food_orders', 'refund_status')) {
                $table->string('refund_status')->default('none')->after('is_paid');
            }
            if (! Schema::hasColumn('food_orders', 'refunded_at')) {
                $table->timestamp('refunded_at')->nullable()->after('refund_status');
            }
        });
    }

    public function down(): void
    {
        Schema::table('food_orders', function (Blueprint $table) {
            if (Schema::hasColumn('food_orders', 'refunded_at')) {
                $table->dropColumn('refunded_at');
            }
            if (Schema::hasColumn('food_orders', 'refund_status')) {
                $table->dropColumn('refund_status');
            }
        });
    }
};
