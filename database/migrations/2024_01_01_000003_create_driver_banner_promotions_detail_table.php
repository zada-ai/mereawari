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
        Schema::create('driver_banner_promotions_detail', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('driver_banner_promotion_id')->comment('Foreign key to driver_banner_promotions');
            $table->string('image')->nullable()->comment('Path to banner promotion image');
            $table->timestamps();

            // Indexes
            $table->index('driver_banner_promotion_id');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('driver_banner_promotions_detail');
    }
};
