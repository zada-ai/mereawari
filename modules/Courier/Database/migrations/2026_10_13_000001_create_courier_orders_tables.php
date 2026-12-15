<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('courier_orders', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // Nullable: a dispatcher may create a job for a walk-in sender with no app account.
            $table->unsignedInteger('user_id')->nullable();
            $table->unsignedInteger('created_by_admin_id')->nullable();
            $table->uuid('request_id')->nullable();
            $table->uuid('zone_id')->nullable();
            $table->uuid('vehicle_type_id')->nullable();

            $table->string('order_no')->unique();
            $table->string('status')->default('placed');
            $table->string('channel')->default('app');
            $table->string('dispatch_mode')->default('pool');
            $table->string('service_level')->default('standard');
            $table->timestamp('scheduled_at')->nullable();

            // Pool / claim state. claimed_by_driver_id IS NULL is the atomic claim guard.
            $table->unsignedInteger('claimed_by_driver_id')->nullable();
            $table->timestamp('claimed_at')->nullable();
            $table->timestamp('pool_expires_at')->nullable();
            $table->decimal('pool_radius_km', 6, 2)->nullable();
            $table->decimal('pickup_lat', 10, 7)->nullable();
            $table->decimal('pickup_lng', 10, 7)->nullable();

            // Pricing breakdown (computed by the quote service, stored for audit).
            $table->decimal('distance_km', 8, 2)->default(0);
            $table->decimal('base_fare', 12, 2)->default(0);
            $table->decimal('distance_fare', 12, 2)->default(0);
            $table->decimal('extra_stop_fare', 12, 2)->default(0);
            $table->decimal('size_fare', 12, 2)->default(0);
            $table->decimal('surcharge', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('service_tax', 12, 2)->default(0);
            $table->decimal('total_price', 12, 2)->default(0);
            $table->decimal('driver_amount', 12, 2)->default(0);
            $table->decimal('platform_amount', 12, 2)->default(0);

            // Payment. cod_amount is goods money the driver collects at drop-off; separate from the fee.
            $table->string('payment_method')->default('cash');
            $table->string('payer')->default('sender');
            $table->boolean('is_paid')->default(false);
            $table->decimal('cod_amount', 12, 2)->default(0);
            $table->boolean('cod_collected')->default(false);
            $table->decimal('declared_value', 12, 2)->default(0);

            // Default proof-of-delivery requirements for the job; stops may override.
            // Shape: {"photo": bool, "otp": bool, "signature": bool}
            $table->json('pod_requirements')->nullable();

            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancellation_reason_code')->nullable();
            $table->boolean('user_rated')->default(false);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->foreign('user_id', 'courier_orders_user_fk')->references('id')->on('users')->nullOnDelete();
            $table->foreign('request_id', 'courier_orders_request_fk')->references('id')->on('requests')->nullOnDelete();
            $table->foreign('zone_id', 'courier_orders_zone_fk')->references('id')->on('zones')->nullOnDelete();
            $table->foreign('claimed_by_driver_id', 'courier_orders_driver_fk')->references('id')->on('drivers')->nullOnDelete();

            $table->index(['user_id', 'status'], 'courier_orders_user_status_idx');
            $table->index(['status', 'dispatch_mode', 'zone_id'], 'courier_orders_pool_idx');
            $table->index(['claimed_by_driver_id', 'status'], 'courier_orders_driver_status_idx');
            $table->index('pool_expires_at', 'courier_orders_pool_expiry_idx');
        });

        Schema::create('courier_stops', function (Blueprint $table) {
            $table->id();
            $table->uuid('courier_order_id');
            // Mirror row in core request_stops so shared navigation/ETA code keeps working.
            $table->unsignedInteger('request_stop_id')->nullable();

            $table->string('type'); // pickup | dropoff
            // Suggested/default order from the quote; driver_sequence is the driver's own choice.
            $table->unsignedSmallInteger('sequence')->default(0);
            $table->unsignedSmallInteger('driver_sequence')->nullable();

            $table->text('address');
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('contact_name')->nullable();
            $table->string('contact_mobile', 20)->nullable();
            $table->text('instructions')->nullable();

            $table->string('status')->default('pending');
            $table->timestamp('arrived_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('failure_reason_code')->nullable();
            $table->text('failure_note')->nullable();

            // Stop-level overrides of the job's proof requirements; null = inherit.
            $table->json('pod_requirements')->nullable();
            $table->string('otp', 10)->nullable();
            $table->decimal('cod_amount', 12, 2)->default(0);
            $table->timestamps();

            $table->foreign('courier_order_id', 'courier_stops_order_fk')->references('id')->on('courier_orders')->cascadeOnDelete();
            $table->foreign('request_stop_id', 'courier_stops_request_stop_fk')->references('id')->on('request_stops')->nullOnDelete();

            $table->index(['courier_order_id', 'sequence'], 'courier_stops_order_seq_idx');
        });

        Schema::create('courier_size_tiers', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->decimal('max_weight_kg', 8, 2)->nullable();
            $table->unsignedSmallInteger('max_length_cm')->nullable();
            $table->unsignedSmallInteger('max_width_cm')->nullable();
            $table->unsignedSmallInteger('max_height_cm')->nullable();
            $table->decimal('fare_amount', 12, 2)->default(0); // flat add-on per parcel in this tier
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::create('courier_parcels', function (Blueprint $table) {
            $table->id();
            $table->uuid('courier_order_id');
            // Each parcel has exactly one pickup and one drop-off; many parcels may share a stop.
            $table->unsignedBigInteger('pickup_stop_id');
            $table->unsignedBigInteger('dropoff_stop_id');
            $table->unsignedBigInteger('size_tier_id')->nullable();

            $table->string('description')->nullable();
            $table->decimal('weight_kg', 8, 2)->nullable();
            $table->unsignedSmallInteger('length_cm')->nullable();
            $table->unsignedSmallInteger('width_cm')->nullable();
            $table->unsignedSmallInteger('height_cm')->nullable();
            $table->decimal('declared_value', 12, 2)->default(0);
            $table->boolean('is_fragile')->default(false);
            $table->string('photo')->nullable();
            $table->string('status')->default('pending');
            $table->timestamps();

            $table->foreign('courier_order_id', 'courier_parcels_order_fk')->references('id')->on('courier_orders')->cascadeOnDelete();
            $table->foreign('pickup_stop_id', 'courier_parcels_pickup_fk')->references('id')->on('courier_stops')->cascadeOnDelete();
            $table->foreign('dropoff_stop_id', 'courier_parcels_dropoff_fk')->references('id')->on('courier_stops')->cascadeOnDelete();
            $table->foreign('size_tier_id', 'courier_parcels_tier_fk')->references('id')->on('courier_size_tiers')->nullOnDelete();

            $table->index('courier_order_id', 'courier_parcels_order_idx');
        });

        Schema::create('courier_stop_proofs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('courier_stop_id');
            $table->unsignedInteger('driver_id')->nullable();
            $table->string('type'); // photo | otp | signature
            $table->string('file_path')->nullable(); // photo / signature image
            $table->string('value')->nullable();     // entered OTP or recipient name
            $table->boolean('verified')->default(false);
            $table->decimal('captured_lat', 10, 7)->nullable();
            $table->decimal('captured_lng', 10, 7)->nullable();
            $table->timestamp('captured_at')->nullable();
            $table->timestamps();

            $table->foreign('courier_stop_id', 'courier_proofs_stop_fk')->references('id')->on('courier_stops')->cascadeOnDelete();
            $table->foreign('driver_id', 'courier_proofs_driver_fk')->references('id')->on('drivers')->nullOnDelete();

            $table->index(['courier_stop_id', 'type'], 'courier_proofs_stop_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_stop_proofs');
        Schema::dropIfExists('courier_parcels');
        Schema::dropIfExists('courier_size_tiers');
        Schema::dropIfExists('courier_stops');
        Schema::dropIfExists('courier_orders');
    }
};
