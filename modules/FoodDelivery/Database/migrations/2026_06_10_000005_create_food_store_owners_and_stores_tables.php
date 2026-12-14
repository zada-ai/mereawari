<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_store_owners')) {
            Schema::create('food_store_owners', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id')->unique();
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->string('company_name')->nullable();
                $table->boolean('approve')->default(false);
                $table->boolean('active')->default(true);
                $table->string('status')->default('pending');
                $table->timestamps();
                $table->softDeletes();
            });
        }

        if (! Schema::hasTable('food_stores')) {
            Schema::create('food_stores', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('user_id');
                $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
                $table->uuid('service_location_id')->nullable();
                $table->uuid('zone_id')->nullable();
                $table->string('name');
                $table->string('branch_code')->nullable();
                $table->string('slug')->unique();
                $table->text('description')->nullable();
                $table->string('logo')->nullable();
                $table->string('banner')->nullable();
                $table->string('phone')->nullable();
                $table->string('email')->nullable();
                $table->text('address')->nullable();
                $table->string('landmark')->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                $table->string('postal_code')->nullable();
                $table->string('city')->nullable();
                $table->boolean('is_veg_only')->default(false);
                $table->decimal('delivery_radius_km', 8, 2)->nullable();
                $table->decimal('minimum_order_value', 10, 2)->nullable();
                $table->string('delivery_fee_type')->default('flat');
                $table->decimal('delivery_fee_flat', 10, 2)->nullable();
                $table->decimal('delivery_fee_per_km', 10, 2)->nullable();
                $table->decimal('delivery_fee_base_distance', 8, 2)->default(0);
                $table->decimal('convenience_fee', 10, 2)->nullable();
                $table->unsignedInteger('preparation_time_mins')->default(30);
                $table->boolean('accepts_scheduled_orders')->default(false);
                $table->boolean('auto_accept_orders')->default(false);
                $table->decimal('admin_commission', 10, 2)->nullable();
                $table->string('commission_type')->nullable();
                $table->string('tax_number')->nullable();
                $table->boolean('approve')->default(false);
                $table->boolean('active')->default(false);
                $table->boolean('is_open')->default(true);
                $table->string('status')->default('pending');
                $table->decimal('rating', 3, 2)->default(0);
                $table->timestamps();
                $table->softDeletes();

                $table->foreign('service_location_id')->references('id')->on('service_locations')->nullOnDelete();
                $table->foreign('zone_id')->references('id')->on('zones')->nullOnDelete();
            });
        }

        if (! Schema::hasTable('food_store_cuisine')) {
            Schema::create('food_store_cuisine', function (Blueprint $table) {
                $table->id();
                $table->foreignId('food_store_id')->constrained('food_stores')->cascadeOnDelete();
                $table->foreignId('food_cuisine_id')->constrained('food_cuisines')->cascadeOnDelete();
                $table->unique(['food_store_id', 'food_cuisine_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('food_store_cuisine');
        Schema::dropIfExists('food_stores');
        Schema::dropIfExists('food_store_owners');
    }
};
