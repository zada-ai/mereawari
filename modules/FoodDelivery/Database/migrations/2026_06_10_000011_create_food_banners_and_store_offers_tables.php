<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_banners')) {
            Schema::create('food_banners', function (Blueprint $table) {
                $table->id();
                $table->string('title');
                $table->string('image')->nullable();
                $table->string('link_type')->default('external');
                $table->string('link_target')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('active')->default(true);
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('food_store_offers')) {
            Schema::create('food_store_offers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('food_store_id');
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('discount_type')->default('percentage');
                $table->decimal('discount_value', 10, 2)->default(0);
                $table->decimal('min_order_value', 10, 2)->nullable();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();

                $table->foreign('food_store_id', 'food_store_offers_store_fk')
                    ->references('id')
                    ->on('food_stores')
                    ->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_store_offers');
        Schema::dropIfExists('food_banners');
    }
};
