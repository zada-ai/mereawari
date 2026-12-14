<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pharmacy_store_owners', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->index();
            $table->string('company_name')->nullable();
            $table->boolean('approve')->default(false);
            $table->boolean('active')->default(true);
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('pharmacy_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->index();
            $table->string('name');
            $table->string('branch_code')->nullable();
            $table->string('slug')->nullable()->index();
            $table->text('description')->nullable();
            $table->string('logo')->nullable();
            $table->string('banner')->nullable();

            $table->uuid('service_location_id')->nullable();
            $table->uuid('zone_id')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('postal_code')->nullable();

            $table->decimal('delivery_radius_km', 6, 2)->nullable();
            $table->decimal('minimum_order_value', 10, 2)->nullable();
            $table->string('delivery_fee_type')->default('flat');
            $table->decimal('delivery_fee_flat', 10, 2)->nullable();
            $table->decimal('delivery_fee_per_km', 10, 2)->default(0);
            $table->decimal('delivery_fee_base_distance', 6, 2)->default(0);
            $table->decimal('convenience_fee', 10, 2)->default(0);
            $table->integer('preparation_time_mins')->default(20);
            $table->boolean('accepts_scheduled_orders')->default(false);
            $table->boolean('auto_accept_orders')->default(false);

            $table->decimal('admin_commission', 10, 2)->nullable();
            $table->string('commission_type')->nullable();

            $table->boolean('approve')->default(false);
            $table->boolean('active')->default(true);
            $table->boolean('is_open')->default(true);
            $table->string('status')->default('pending');

            $table->decimal('rating', 3, 2)->default(0);
            $table->unsignedInteger('rating_count')->default(0);

            // Flat payout fields (v1 — no dynamic payout-method schema, mirrors Food's legacy fields)
            $table->string('payout_account_name')->nullable();
            $table->string('payout_account_number')->nullable();
            $table->string('payout_ifsc_code')->nullable();
            $table->string('payout_upi_id')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['latitude', 'longitude']);
            $table->foreign('service_location_id')->references('id')->on('service_locations')->nullOnDelete();
            $table->foreign('zone_id')->references('id')->on('zones')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pharmacy_stores');
        Schema::dropIfExists('pharmacy_store_owners');
    }
};
