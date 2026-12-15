<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pharmacy_store_payouts', function (Blueprint $table) {
            $table->text('notes')->nullable()->after('payout_snapshot');
        });
    }

    public function down(): void
    {
        Schema::table('pharmacy_store_payouts', function (Blueprint $table) {
            $table->dropColumn('notes');
        });
    }
};
