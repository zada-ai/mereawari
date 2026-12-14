<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('franchise_earnings', function (Blueprint $table) {
            $table->string('type')->default('ride_commission')->after('amount')->comment('Type: ride_commission, referral_reward');
            $table->text('description')->nullable()->after('type');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('approved')->after('description');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('franchise_earnings', function (Blueprint $table) {
            $table->dropColumn(['type', 'description', 'status']);
        });
    }
};
