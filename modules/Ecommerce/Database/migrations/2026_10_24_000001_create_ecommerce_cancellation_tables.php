<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ecommerce_cancellation_policies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code')->unique();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            // Free to cancel for this long after placing / after the seller confirmed.
            $table->unsignedInteger('free_cancel_seconds')->default(120);
            $table->unsignedInteger('soft_after_confirm_seconds')->default(120);
            // May the customer still cancel (for a fee) once the parcel is packed, until the courier has picked it up?
            $table->boolean('allow_until_picked_up')->default(true);
            // Paid to the courier out of the fee when the customer cancels with a courier already on the way to the seller.
            $table->decimal('driver_comp_assigned', 10, 2)->default(20);
            $table->timestamps();
        });

        Schema::create('ecommerce_cancellation_fee_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_cancellation_policy_id');
            $table->foreign('ecommerce_cancellation_policy_id', 'ecfr_policy_fk')->references('id')->on('ecommerce_cancellation_policies')->cascadeOnDelete();
            $table->string('stage'); // placed, seller_confirmed, packed, awaiting_courier, courier_assigned
            $table->string('fee_type')->default('percent'); // percent | fixed
            $table->decimal('fee_value', 10, 2)->default(0);
            $table->decimal('fee_cap', 10, 2)->nullable();
            // How much of the delivery charge goes back to the customer.
            $table->decimal('delivery_refund_pct', 5, 2)->default(100);
            $table->string('warning_key')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['ecommerce_cancellation_policy_id', 'stage'], 'ecfr_policy_stage_uq');
        });

        Schema::create('ecommerce_sub_order_cancellations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('ecommerce_sub_order_id');
            $table->foreign('ecommerce_sub_order_id', 'ecsoc_sub_order_fk')->references('id')->on('ecommerce_sub_orders')->cascadeOnDelete();
            $table->foreignId('ecommerce_cancellation_policy_id')->nullable();
            $table->string('stage');
            $table->string('reason', 255)->nullable();
            $table->decimal('chargeable_base', 12, 2)->default(0);
            $table->decimal('customer_fee', 12, 2)->default(0);
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->decimal('delivery_refund', 12, 2)->default(0);
            $table->decimal('driver_compensation', 12, 2)->default(0);
            $table->decimal('platform_amount', 12, 2)->default(0);
            $table->boolean('was_paid')->default(true);
            $table->timestamps();

            $table->unique('ecommerce_sub_order_id');
        });

        Schema::table('ecommerce_sub_orders', function (Blueprint $table) {
            // What the customer paid for cancelling this share (kept from their refund). Platform revenue.
            $table->decimal('cancellation_fee', 10, 2)->default(0);
        });

        $this->seedDefault();
    }

    public function down(): void
    {
        Schema::table('ecommerce_sub_orders', fn (Blueprint $t) => $t->dropColumn('cancellation_fee'));
        Schema::dropIfExists('ecommerce_sub_order_cancellations');
        Schema::dropIfExists('ecommerce_cancellation_fee_rules');
        Schema::dropIfExists('ecommerce_cancellation_policies');
    }

    /** The same shape as the Food and Grocery defaults, with the marketplace's own stages. */
    private function seedDefault(): void
    {
        $now = now();
        $policyId = DB::table('ecommerce_cancellation_policies')->insertGetId([
            'name' => 'Default Marketplace Cancellation Policy', 'code' => 'default', 'is_default' => true, 'is_active' => true,
            'free_cancel_seconds' => 120, 'soft_after_confirm_seconds' => 120, 'allow_until_picked_up' => true, 'driver_comp_assigned' => 20,
            'created_at' => $now, 'updated_at' => $now,
        ]);

        // stage, fee %, delivery refund %, warning key, sort
        foreach ([
            ['placed', 0, 100, 'free_cancel', 10],
            ['seller_confirmed', 8, 100, 'confirmed_warning', 20],
            ['packed', 40, 50, 'packed_warning', 30],
            ['awaiting_courier', 45, 50, 'awaiting_courier_warning', 40],
            ['courier_assigned', 55, 0, 'courier_assigned_warning', 50],
        ] as [$stage, $fee, $delivery, $warning, $sort]) {
            DB::table('ecommerce_cancellation_fee_rules')->insert([
                'ecommerce_cancellation_policy_id' => $policyId, 'stage' => $stage, 'fee_type' => 'percent', 'fee_value' => $fee,
                'fee_cap' => null, 'delivery_refund_pct' => $delivery, 'warning_key' => $warning, 'sort_order' => $sort, 'is_active' => true,
                'created_at' => $now, 'updated_at' => $now,
            ]);
        }
    }
};
