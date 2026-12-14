<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('food_stores', function (Blueprint $table) {
            if (! Schema::hasColumn('food_stores', 'payout_account_name')) {
                $table->string('payout_account_name')->nullable()->after('rating');
            }
            if (! Schema::hasColumn('food_stores', 'payout_account_number')) {
                $table->string('payout_account_number')->nullable()->after('payout_account_name');
            }
            if (! Schema::hasColumn('food_stores', 'payout_ifsc_code')) {
                $table->string('payout_ifsc_code')->nullable()->after('payout_account_number');
            }
            if (! Schema::hasColumn('food_stores', 'payout_upi_id')) {
                $table->string('payout_upi_id')->nullable()->after('payout_ifsc_code');
            }
        });
    }

    public function down(): void
    {
        Schema::table('food_stores', function (Blueprint $table) {
            foreach (['payout_account_name', 'payout_account_number', 'payout_ifsc_code', 'payout_upi_id'] as $column) {
                if (Schema::hasColumn('food_stores', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
