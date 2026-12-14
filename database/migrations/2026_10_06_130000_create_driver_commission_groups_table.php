<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_commission_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // 1 = percentage, 2 = fixed amount (same convention as zone_types.admin_commission_type_from_driver)
            $table->tinyInteger('commission_type')->default(1);
            $table->double('commission_value', 10, 2)->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('drivers', function (Blueprint $table) {
            // Only meaningful for individual drivers (owner_id IS NULL). Null = use the zone-type rate.
            $table->unsignedBigInteger('commission_group_id')->nullable()->after('owner_id');
            $table->index('commission_group_id');
        });
    }

    public function down(): void
    {
        Schema::table('drivers', function (Blueprint $table) {
            $table->dropIndex(['commission_group_id']);
            $table->dropColumn('commission_group_id');
        });

        Schema::dropIfExists('driver_commission_groups');
    }
};
