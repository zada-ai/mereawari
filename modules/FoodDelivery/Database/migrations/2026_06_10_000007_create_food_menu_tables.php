<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_menu_categories')) {
            Schema::create('food_menu_categories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('food_store_id')->constrained('food_stores')->cascadeOnDelete();
                $table->string('name');
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('active')->default(true);
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('food_menu_items')) {
            Schema::create('food_menu_items', function (Blueprint $table) {
                $table->id();
                $table->foreignId('food_menu_category_id')->constrained('food_menu_categories')->cascadeOnDelete();
                $table->foreignId('food_store_id')->constrained('food_stores')->cascadeOnDelete();
                $table->string('name');
                $table->text('description')->nullable();
                $table->string('image')->nullable();
                $table->decimal('base_price', 10, 2)->default(0);
                $table->decimal('discount', 10, 2)->nullable();
                $table->string('discount_type')->nullable();
                $table->string('food_type')->default('veg');
                $table->boolean('is_available')->default(true);
                $table->unsignedInteger('preparation_time_mins')->nullable();
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('active')->default(true);
                $table->boolean('has_variants')->default(false);
                $table->timestamps();
                $table->softDeletes();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_menu_items');
        Schema::dropIfExists('food_menu_categories');
    }
};
