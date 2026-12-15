<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('grocery_cancellation_policies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->string('code')->unique();
            $table->boolean('is_default')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('free_cancel_seconds')->default(90);
            $table->unsignedInteger('soft_after_accept_seconds')->default(120);
            $table->unsignedInteger('accept_timeout_mins')->default(12);
            $table->boolean('allow_until_picked_up')->default(true);
            $table->decimal('driver_comp_assigned', 10, 2)->default(20);
            $table->decimal('driver_comp_arrived', 10, 2)->default(40);
            $table->decimal('store_comp_preparing_pct', 5, 2)->default(30);
            $table->unsignedInteger('store_free_cancel_quota_monthly')->default(5);
            $table->decimal('store_penalty_amount', 10, 2)->default(50);
            $table->json('meta')->nullable();
            $table->timestamps();
        });

        Schema::create('grocery_cancellation_fee_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('grocery_cancellation_policy_id');
            $table->string('stage'); // pending_payment, placed, store_accepted, picking, packed, ready_for_pickup, driver_assigned, picked_up
            $table->string('cancelled_by'); // user, store, driver, admin, auto
            $table->string('fee_type')->default('percent');
            $table->decimal('fee_value', 10, 2)->default(0);
            $table->decimal('fee_cap', 10, 2)->nullable();
            $table->decimal('delivery_refund_pct', 5, 2)->default(100);
            $table->string('warning_key')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('grocery_cancellation_policy_id', 'gcfr_policy_fk')
                ->references('id')->on('grocery_cancellation_policies')->cascadeOnDelete();
            $table->unique(
                ['grocery_cancellation_policy_id', 'stage', 'cancelled_by'],
                'gcfr_policy_stage_actor_uq'
            );
        });

        Schema::create('grocery_cancellation_reasons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->string('actor'); // customer, store, driver, admin, system
            $table->string('label');
            $table->string('analytics_tag');
            $table->boolean('requires_note')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('grocery_order_cancellations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('grocery_order_id');
            $table->string('cancelled_by');
            $table->string('stage');
            $table->uuid('reason_id')->nullable();
            $table->string('reason_code')->nullable();
            $table->text('reason_text')->nullable();
            $table->uuid('policy_id')->nullable();
            $table->string('idempotency_key')->nullable()->unique();
            $table->decimal('chargeable_base', 12, 2)->default(0);
            $table->decimal('customer_fee', 12, 2)->default(0);
            $table->decimal('refund_amount', 12, 2)->default(0);
            $table->decimal('driver_compensation', 12, 2)->default(0);
            $table->decimal('store_compensation', 12, 2)->default(0);
            $table->decimal('platform_amount', 12, 2)->default(0);
            $table->string('refund_channel')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->foreign('grocery_order_id')->references('id')->on('grocery_orders')->cascadeOnDelete();
            $table->index(['grocery_order_id', 'cancelled_by']);
        });

        Schema::create('grocery_cancellation_fee_breakdowns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('grocery_order_cancellation_id');
            $table->string('label');
            $table->string('code');
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('party')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('grocery_order_cancellation_id', 'gcfb_cancel_fk')
                ->references('id')->on('grocery_order_cancellations')->cascadeOnDelete();
        });

        Schema::create('grocery_compensations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('grocery_order_id');
            $table->uuid('grocery_order_cancellation_id')->nullable();
            $table->string('party');
            $table->uuid('party_id')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('status')->default('pending');
            $table->string('remarks')->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->foreign('grocery_order_id')->references('id')->on('grocery_orders')->cascadeOnDelete();
            $table->foreign('grocery_order_cancellation_id', 'gc_cancel_fk')
                ->references('id')->on('grocery_order_cancellations')->nullOnDelete();
        });

        $this->seedDefaultPolicyAndReasons();
    }

    public function down(): void
    {
        Schema::dropIfExists('grocery_compensations');
        Schema::dropIfExists('grocery_cancellation_fee_breakdowns');
        Schema::dropIfExists('grocery_order_cancellations');
        Schema::dropIfExists('grocery_cancellation_reasons');
        Schema::dropIfExists('grocery_cancellation_fee_rules');
        Schema::dropIfExists('grocery_cancellation_policies');
    }

    private function seedDefaultPolicyAndReasons(): void
    {
        $policyId = (string) Str::uuid();
        $now = now();

        DB::table('grocery_cancellation_policies')->insert([
            'id' => $policyId,
            'name' => 'Default Grocery Cancellation Policy',
            'code' => 'default',
            'is_default' => true,
            'is_active' => true,
            'free_cancel_seconds' => 90,
            'soft_after_accept_seconds' => 120,
            'accept_timeout_mins' => 12,
            'allow_until_picked_up' => true,
            'driver_comp_assigned' => 20,
            'driver_comp_arrived' => 40,
            'store_comp_preparing_pct' => 30,
            'store_free_cancel_quota_monthly' => 5,
            'store_penalty_amount' => 50,
            'meta' => json_encode(['source' => 'grocery_v1']),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $rules = [
            ['pending_payment', 'user', 'percent', 0, 100, 'free_cancel', 10],
            ['placed', 'user', 'percent', 0, 100, 'free_cancel', 20],
            ['store_accepted', 'user', 'percent', 8, 100, 'accepted_warning', 30],
            ['picking', 'user', 'percent', 25, 100, 'picking_warning', 40],
            ['packed', 'user', 'percent', 40, 50, 'packed_warning', 50],
            ['ready_for_pickup', 'user', 'percent', 45, 50, 'ready_warning', 55],
            ['driver_assigned', 'user', 'percent', 55, 0, 'driver_assigned_warning', 60],
            ['driver_arrived_store', 'user', 'percent', 65, 0, 'driver_arrived_warning', 70],
            ['picked_up', 'user', 'percent', 100, 0, 'picked_up_block', 80],
            ['placed', 'store', 'percent', 0, 100, null, 90],
            ['store_accepted', 'store', 'percent', 0, 100, null, 100],
            ['picking', 'store', 'percent', 0, 100, null, 110],
            ['packed', 'store', 'percent', 0, 100, null, 115],
            ['ready_for_pickup', 'store', 'percent', 0, 100, null, 120],
            ['driver_assigned', 'store', 'percent', 0, 100, null, 130],
            ['driver_assigned', 'driver', 'percent', 0, 100, null, 140],
            ['driver_arrived_store', 'driver', 'percent', 0, 100, null, 150],
            ['picked_up', 'driver', 'percent', 0, 0, 'failed_delivery', 160],
            ['placed', 'auto', 'percent', 0, 100, null, 170],
            ['pending_payment', 'auto', 'percent', 0, 100, null, 180],
        ];

        foreach ($rules as [$stage, $by, $type, $value, $deliveryPct, $warning, $sort]) {
            DB::table('grocery_cancellation_fee_rules')->insert([
                'id' => (string) Str::uuid(),
                'grocery_cancellation_policy_id' => $policyId,
                'stage' => $stage,
                'cancelled_by' => $by,
                'fee_type' => $type,
                'fee_value' => $value,
                'fee_cap' => null,
                'delivery_refund_pct' => $deliveryPct,
                'warning_key' => $warning,
                'sort_order' => $sort,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $reasons = [
            ['cust_changed_mind', 'customer', 'Changed my mind', 'cust_changed_mind', false, 10],
            ['cust_ordered_wrong', 'customer', 'Ordered by mistake', 'cust_ordered_wrong', false, 20],
            ['cust_address_issue', 'customer', 'Wrong delivery address', 'cust_address_issue', false, 30],
            ['cust_too_late', 'customer', 'Taking too long', 'cust_too_late', false, 40],
            ['cust_alternative', 'customer', 'Found another option', 'cust_alternative', false, 50],
            ['cust_duplicate', 'customer', 'Duplicate order', 'cust_duplicate', false, 60],
            ['cust_other', 'customer', 'Other', 'cust_other', true, 70],
            ['store_oos', 'store', 'Item out of stock', 'store_oos', false, 10],
            ['store_closed', 'store', 'Store closed', 'store_closed', false, 30],
            ['store_high_demand', 'store', 'Too many orders', 'store_high_demand', false, 50],
            ['store_fraud', 'store', 'Suspected fraud', 'store_fraud', true, 60],
            ['store_other', 'store', 'Other', 'store_other', true, 70],
            ['drv_vehicle', 'driver', 'Vehicle issue', 'drv_vehicle', false, 10],
            ['drv_find_store', 'driver', 'Could not find store', 'drv_find_store', false, 20],
            ['drv_store_delay', 'driver', 'Store delay', 'drv_store_delay', false, 30],
            ['drv_cust_unreachable', 'driver', 'Customer unreachable', 'drv_cust_unreachable', false, 40],
            ['drv_wrong_address', 'driver', 'Wrong address', 'drv_wrong_address', false, 50],
            ['drv_accident', 'driver', 'Accident / emergency', 'drv_accident', true, 60],
            ['drv_other', 'driver', 'Other', 'drv_other', true, 70],
            ['sys_unpaid', 'system', 'Payment timeout', 'sys_unpaid', false, 10],
            ['sys_unaccepted', 'system', 'Store did not accept', 'sys_unaccepted', false, 20],
            ['admin_override', 'admin', 'Support override', 'admin_override', true, 10],
        ];

        foreach ($reasons as [$code, $actor, $label, $tag, $note, $sort]) {
            DB::table('grocery_cancellation_reasons')->insert([
                'id' => (string) Str::uuid(),
                'code' => $code,
                'actor' => $actor,
                'label' => $label,
                'analytics_tag' => $tag,
                'requires_note' => $note,
                'is_active' => true,
                'sort_order' => $sort,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
