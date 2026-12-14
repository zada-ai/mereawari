<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pharmacy_order_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('pharmacy_order_id')->unique();
            $table->unsignedInteger('user_id');
            $table->foreignId('pharmacy_store_id');
            $table->unsignedTinyInteger('store_rating')->nullable();
            $table->text('store_comment')->nullable();
            $table->boolean('skipped')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->foreign('pharmacy_order_id')->references('id')->on('pharmacy_orders')->cascadeOnDelete();
        });

        Schema::create('pharmacy_order_item_ratings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('pharmacy_order_review_id');
            $table->unsignedBigInteger('pharmacy_order_item_id');
            $table->unsignedBigInteger('pharmacy_product_id');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->foreign('pharmacy_order_review_id', 'poir_review_fk')
                ->references('id')->on('pharmacy_order_reviews')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_order_item_ratings');
        Schema::dropIfExists('pharmacy_order_reviews');
    }
};
