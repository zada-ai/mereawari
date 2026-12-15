<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecommerce_store_owners', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->index();
            $table->string('company_name')->nullable();
            $table->boolean('approve')->default(false);
            $table->boolean('active')->default(true);
            $table->string('status')->default('pending');
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('ecommerce_stores', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('user_id')->index();
            $table->string('name');
            $table->string('branch_code')->nullable();
            $table->string('slug')->nullable()->index();
            $table->text('description')->nullable();
            $table->string('logo')->nullable();
            $table->string('banner')->nullable();

            // Pickup point: where Courier collects this seller's parcels.
            $table->uuid('service_location_id')->nullable();
            $table->uuid('zone_id')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('address')->nullable();
            $table->string('city')->nullable();
            $table->string('postal_code')->nullable();

            // Shipping is quoted per sub-order from Courier pricing; these are the seller's own knobs.
            $table->decimal('handling_fee', 10, 2)->default(0);
            // Order value (this seller's items) above which the seller absorbs shipping. Null = never free.
            $table->decimal('free_shipping_threshold', 10, 2)->nullable();
            // Time the seller needs to pack an order once confirmed.
            $table->integer('preparation_time_mins')->default(240);
            $table->boolean('auto_accept_orders')->default(false);

            // Per-seller override of the category commission; null = use category / global rate.
            $table->decimal('admin_commission', 10, 2)->nullable();
            $table->string('commission_type')->nullable();

            $table->boolean('approve')->default(false);
            // Approved sellers are live: the admin approve flow sets both flags.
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
            $table->foreign('service_location_id', 'ecom_store_loc_fk')->references('id')->on('service_locations')->nullOnDelete();
            $table->foreign('zone_id', 'ecom_store_zone_fk')->references('id')->on('zones')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ecommerce_stores');
        Schema::dropIfExists('ecommerce_store_owners');
    }
};
