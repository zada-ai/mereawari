<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grocery_order_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('grocery_order_id')->unique();
            $table->unsignedInteger('user_id');
            $table->foreignId('grocery_store_id');
            $table->unsignedTinyInteger('store_rating')->nullable();
            $table->text('store_comment')->nullable();
            $table->boolean('skipped')->default(false);
            $table->timestamp('submitted_at')->nullable();
            $table->timestamps();

            $table->foreign('grocery_order_id')->references('id')->on('grocery_orders')->cascadeOnDelete();
        });

        Schema::create('grocery_order_item_ratings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('grocery_order_review_id');
            $table->unsignedBigInteger('grocery_order_item_id');
            $table->unsignedBigInteger('grocery_product_id');
            $table->unsignedTinyInteger('rating')->nullable();
            $table->text('comment')->nullable();
            $table->timestamps();

            $table->foreign('grocery_order_review_id', 'goir_review_fk')
                ->references('id')->on('grocery_order_reviews')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('grocery_order_item_ratings');
        Schema::dropIfExists('grocery_order_reviews');
    }
};
