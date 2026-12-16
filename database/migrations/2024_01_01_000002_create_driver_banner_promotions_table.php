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
        Schema::create('driver_banner_promotions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->comment('User ID (driver or owner)');
            $table->string('banner_promotion_plan')->nullable()->comment('Selected promotion plan');
            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending')->comment('Promotion status');
            $table->decimal('bonus_amount', 10, 2)->nullable()->comment('Bonus amount awarded');
            $table->text('admin_remarks')->nullable()->comment('Admin remarks/comments');
            $table->timestamps();

            // Indexes
            $table->index('user_id');
            $table->index('status');
            $table->index('created_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('driver_banner_promotions');
    }
};
