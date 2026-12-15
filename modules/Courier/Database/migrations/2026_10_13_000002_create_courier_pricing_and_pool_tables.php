<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Pricing: base + per-km + per-extra-stop; size-tier add-ons live in courier_size_tiers.
        // Resolution order for a quote: (zone + vehicle type) > (zone) > (vehicle type) > global default.
        Schema::create('courier_pricing_rules', function (Blueprint $table) {
            $table->id();
            $table->uuid('zone_id')->nullable();
            $table->uuid('vehicle_type_id')->nullable();
            $table->string('service_level')->default('standard');

            $table->decimal('base_fare', 12, 2)->default(0);
            $table->decimal('base_distance_km', 8, 2)->default(0); // km included in base fare
            $table->decimal('per_km_fare', 12, 2)->default(0);
            $table->decimal('per_extra_stop_fare', 12, 2)->default(0); // charged for every stop beyond pickup + first drop-off
            $table->decimal('min_fare', 12, 2)->default(0);
            $table->decimal('express_multiplier', 5, 2)->default(1);
            $table->decimal('platform_commission_percent', 5, 2)->default(0);
            $table->decimal('cod_fee_percent', 5, 2)->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->foreign('zone_id', 'courier_pricing_zone_fk')->references('id')->on('zones')->cascadeOnDelete();
            $table->foreign('vehicle_type_id', 'courier_pricing_vehicle_fk')->references('id')->on('vehicle_types')->cascadeOnDelete();

            $table->unique(['zone_id', 'vehicle_type_id', 'service_level'], 'courier_pricing_scope_unique');
        });

        // Allowlist of taxi vehicle types eligible for courier; empty = all allowed
        // (mirrors pharmacy_delivery_vehicle_types / food_delivery_vehicle_types).
        Schema::create('courier_delivery_vehicle_types', function (Blueprint $table) {
            $table->id();
            $table->uuid('vehicle_type_id')->unique();
            $table->timestamps();

            $table->foreign('vehicle_type_id')->references('id')->on('vehicle_types')->cascadeOnDelete();
        });

        // Audit trail of claim / release / expiry; also drives release penalties.
        Schema::create('courier_claim_history', function (Blueprint $table) {
            $table->id();
            $table->uuid('courier_order_id');
            $table->unsignedInteger('driver_id')->nullable();
            $table->string('action'); // claimed | released | expired | reassigned
            $table->string('reason')->nullable();
            $table->decimal('penalty_amount', 12, 2)->default(0);
            $table->timestamp('created_at')->nullable();

            $table->foreign('courier_order_id', 'courier_claims_order_fk')->references('id')->on('courier_orders')->cascadeOnDelete();
            $table->foreign('driver_id', 'courier_claims_driver_fk')->references('id')->on('drivers')->nullOnDelete();

            $table->index(['driver_id', 'action', 'created_at'], 'courier_claims_driver_action_idx');
        });

        // A driver hiding a pool job from their own list ("not interested").
        Schema::create('courier_pool_skips', function (Blueprint $table) {
            $table->id();
            $table->uuid('courier_order_id');
            $table->unsignedInteger('driver_id');
            $table->timestamp('created_at')->nullable();

            $table->foreign('courier_order_id', 'courier_skips_order_fk')->references('id')->on('courier_orders')->cascadeOnDelete();
            $table->foreign('driver_id', 'courier_skips_driver_fk')->references('id')->on('drivers')->cascadeOnDelete();

            $table->unique(['courier_order_id', 'driver_id'], 'courier_skips_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('courier_pool_skips');
        Schema::dropIfExists('courier_claim_history');
        Schema::dropIfExists('courier_delivery_vehicle_types');
        Schema::dropIfExists('courier_pricing_rules');
    }
};
