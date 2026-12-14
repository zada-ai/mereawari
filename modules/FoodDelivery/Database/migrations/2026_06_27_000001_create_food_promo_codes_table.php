<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_promo_codes')) {
            Schema::create('food_promo_codes', function (Blueprint $table) {
                $table->id();
                $table->string('code')->unique();
                $table->string('type')->default('percentage'); // percentage | flat
                $table->decimal('value', 12, 2)->default(0);
                $table->decimal('min_order_value', 12, 2)->default(0);
                $table->decimal('max_discount_amount', 12, 2)->nullable();
                $table->unsignedInteger('total_uses_limit')->nullable();
                $table->unsignedInteger('per_user_limit')->default(1);
                $table->foreignId('store_id')->nullable()->constrained('food_stores')->nullOnDelete();
                $table->timestamp('starts_at')->nullable();
                $table->timestamp('ends_at')->nullable();
                $table->boolean('active')->default(true);
                $table->timestamps();

                $table->index('code', 'food_promo_codes_code_idx');
                $table->index(['active', 'starts_at', 'ends_at'], 'food_promo_codes_active_idx');
            });
        }

        if (! Schema::hasTable('food_promo_code_usages')) {
            Schema::create('food_promo_code_usages', function (Blueprint $table) {
                $table->id();
                $table->foreignId('promo_code_id')->constrained('food_promo_codes')->cascadeOnDelete();
                $table->unsignedInteger('user_id');
                $table->uuid('food_order_id')->nullable();
                $table->decimal('discount_applied', 12, 2)->default(0);
                $table->timestamps();

                $table->foreign('user_id', 'food_promo_usages_user_fk')
                    ->references('id')
                    ->on('users')
                    ->cascadeOnDelete();

                $table->foreign('food_order_id', 'food_promo_usages_order_fk')
                    ->references('id')
                    ->on('food_orders')
                    ->nullOnDelete();

                $table->index(['promo_code_id', 'user_id'], 'food_promo_usages_code_user_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_promo_code_usages');
        Schema::dropIfExists('food_promo_codes');
    }
};
