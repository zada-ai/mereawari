<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A discount on the delivery fare, before tax. The platform funds it: the driver is still paid on
        // the full fare and the platform's share shrinks by the discount.
        Schema::create('courier_promo_codes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('description', 190)->nullable();
            $table->string('type', 12)->default('percent'); // percent | flat
            $table->decimal('value', 12, 2)->default(0);
            $table->decimal('min_fare', 12, 2)->default(0);
            $table->decimal('max_discount', 12, 2)->nullable();
            $table->unsignedInteger('total_uses_limit')->nullable();
            $table->unsignedInteger('per_user_limit')->nullable();
            $table->boolean('first_order_only')->default(false);
            $table->uuid('zone_id')->nullable();
            $table->string('service_level', 20)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->foreign('zone_id', 'courier_promo_zone_fk')->references('id')->on('zones')->nullOnDelete();
        });

        // One row per redemption. A job that ends with the customer refunded in full releases its
        // redemption (released_at), so the code can be used again; one that kept a cancellation fee does not.
        Schema::create('courier_promo_code_usages', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('promo_code_id');
            $table->unsignedInteger('user_id')->nullable();
            $table->uuid('courier_order_id')->unique();
            $table->decimal('discount_applied', 12, 2)->default(0);
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->foreign('promo_code_id', 'courier_promo_usage_promo_fk')->references('id')->on('courier_promo_codes')->cascadeOnDelete();
            $table->foreign('courier_order_id', 'courier_promo_usage_order_fk')->references('id')->on('courier_orders')->cascadeOnDelete();
            $table->index(['promo_code_id', 'user_id', 'released_at'], 'courier_promo_usage_idx');
        });

        Schema::table('courier_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('promo_code_id')->nullable()->after('discount');
            $table->string('promo_code', 40)->nullable()->after('promo_code_id');
        });
    }

    public function down(): void
    {
        Schema::table('courier_orders', function (Blueprint $table) {
            $table->dropColumn(['promo_code_id', 'promo_code']);
        });
        Schema::dropIfExists('courier_promo_code_usages');
        Schema::dropIfExists('courier_promo_codes');
    }
};
