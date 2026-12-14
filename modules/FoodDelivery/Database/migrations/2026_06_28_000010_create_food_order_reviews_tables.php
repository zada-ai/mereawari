<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('food_orders', 'user_rated')) {
            Schema::table('food_orders', function (Blueprint $table) {
                $table->boolean('user_rated')->default(false)->after('cancelled_at');
                $table->timestamp('rated_at')->nullable()->after('user_rated');
            });
        }

        if (! Schema::hasColumn('food_stores', 'rating_count')) {
            Schema::table('food_stores', function (Blueprint $table) {
                $table->unsignedInteger('rating_count')->default(0)->after('rating');
            });
        }

        if (Schema::hasTable('food_order_reviews') && ! Schema::hasTable('food_order_item_ratings')) {
            Schema::drop('food_order_reviews');
        }

        if (! Schema::hasTable('food_order_reviews')) {
            Schema::create('food_order_reviews', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('food_order_id')->unique();
                $table->unsignedInteger('user_id');
                $table->foreignId('food_store_id');
                $table->unsignedTinyInteger('store_rating')->nullable();
                $table->text('store_comment')->nullable();
                $table->boolean('skipped')->default(false);
                $table->timestamp('submitted_at')->nullable();
                $table->timestamps();

                $table->foreign('food_order_id')->references('id')->on('food_orders')->cascadeOnDelete();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->foreign('food_store_id')->references('id')->on('food_stores')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('food_order_item_ratings')) {
            Schema::create('food_order_item_ratings', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->uuid('food_order_review_id');
                $table->foreignId('food_order_item_id');
                $table->foreignId('food_menu_item_id');
                $table->unsignedTinyInteger('rating');
                $table->text('comment')->nullable();
                $table->timestamps();

                $table->foreign('food_order_review_id')->references('id')->on('food_order_reviews')->cascadeOnDelete();
                $table->foreign('food_order_item_id')->references('id')->on('food_order_items')->cascadeOnDelete();
                $table->foreign('food_menu_item_id')->references('id')->on('food_menu_items')->cascadeOnDelete();
                $table->unique(['food_order_review_id', 'food_order_item_id'], 'food_order_item_ratings_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_order_item_ratings');
        Schema::dropIfExists('food_order_reviews');

        if (Schema::hasColumn('food_stores', 'rating_count')) {
            Schema::table('food_stores', function (Blueprint $table) {
                $table->dropColumn('rating_count');
            });
        }

        if (Schema::hasColumn('food_orders', 'user_rated')) {
            Schema::table('food_orders', function (Blueprint $table) {
                $table->dropColumn(['user_rated', 'rated_at']);
            });
        }
    }
};
