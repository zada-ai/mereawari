<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicle_types', function (Blueprint $table) {
            if (!Schema::hasColumn('vehicle_types', 'weekly_banner_promotion_amount')) {
                $table->decimal('weekly_banner_promotion_amount', 10, 2)->default(0);
            }
            if (!Schema::hasColumn('vehicle_types', 'monthly_banner_promotion_amount')) {
                $table->decimal('monthly_banner_promotion_amount', 10, 2)->default(0);
            }
        });
    }

    public function down(): void
    {
        Schema::table('vehicle_types', function (Blueprint $table) {
            if (Schema::hasColumn('vehicle_types', 'weekly_banner_promotion_amount')) {
                $table->dropColumn('weekly_banner_promotion_amount');
            }
            if (Schema::hasColumn('vehicle_types', 'monthly_banner_promotion_amount')) {
                $table->dropColumn('monthly_banner_promotion_amount');
            }
        });
    }
};
