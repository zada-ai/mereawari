<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('ecommerce_wishlist_items')) {
            return;
        }
        Schema::create('ecommerce_wishlist_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('ecommerce_product_id');
            $table->timestamps();

            // One row per customer and product; adding twice is a no-op.
            $table->unique(['user_id', 'ecommerce_product_id'], 'ecommerce_wishlist_unique');
            $table->index(['user_id', 'id'], 'ecommerce_wishlist_user_recent');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecommerce_wishlist_items');
    }
};
