<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_menu_item_variant_groups')) {
            Schema::create('food_menu_item_variant_groups', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('food_menu_item_id');
                $table->string('name');
                $table->boolean('is_required')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->foreign('food_menu_item_id', 'food_menu_var_groups_item_fk')
                    ->references('id')->on('food_menu_items')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('food_menu_item_variant_options')) {
            Schema::create('food_menu_item_variant_options', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('food_menu_item_variant_group_id');
                $table->string('name');
                $table->decimal('price', 10, 2)->default(0);
                $table->boolean('is_default')->default(false);
                $table->boolean('active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->foreign('food_menu_item_variant_group_id', 'food_menu_var_opts_group_fk')
                    ->references('id')->on('food_menu_item_variant_groups')->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('food_menu_item_addons')) {
            Schema::create('food_menu_item_addons', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('food_menu_item_id');
                $table->string('name');
                $table->decimal('price', 10, 2)->default(0);
                $table->string('food_type')->default('veg');
                $table->unsignedInteger('max_quantity')->default(1);
                $table->unsignedInteger('sort_order')->default(0);
                $table->boolean('active')->default(true);
                $table->timestamps();

                $table->foreign('food_menu_item_id', 'food_menu_addons_item_fk')
                    ->references('id')->on('food_menu_items')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_menu_item_addons');
        Schema::dropIfExists('food_menu_item_variant_options');
        Schema::dropIfExists('food_menu_item_variant_groups');
    }
};
