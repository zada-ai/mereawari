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
        Schema::create('food_cancellation_policies', function (Blueprint $table) {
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

        Schema::create('food_cancellation_fee_rules', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('food_cancellation_policy_id');
            $table->string('stage'); // pending_payment, placed, store_accepted, preparing, ...
            $table->string('cancelled_by'); // user, store, driver, admin, auto
            $table->string('fee_type')->default('percent'); // fixed|percent|multiplier
            $table->decimal('fee_value', 10, 2)->default(0);
            $table->decimal('fee_cap', 10, 2)->nullable();
            $table->decimal('delivery_refund_pct', 5, 2)->default(100);
            $table->string('warning_key')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->foreign('food_cancellation_policy_id', 'fcfr_policy_fk')
                ->references('id')
                ->on('food_cancellation_policies')
                ->cascadeOnDelete();
            $table->unique(
                ['food_cancellation_policy_id', 'stage', 'cancelled_by'],
                'fcfr_policy_stage_actor_uq'
            );
        });

        Schema::create('food_cancellation_reasons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('code')->unique();
            $table->string('actor'); // customer, restaurant, driver, admin, system
            $table->string('label');
            $table->string('analytics_tag');
            $table->boolean('requires_note')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('food_order_cancellations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('food_order_id');
            $table->string('cancelled_by'); // user, store, driver, admin, auto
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

            $table->foreign('food_order_id')->references('id')->on('food_orders')->cascadeOnDelete();
            $table->index(['food_order_id', 'cancelled_by']);
        });

        Schema::create('food_cancellation_fee_breakdowns', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('food_order_cancellation_id');
            $table->string('label');
            $table->string('code');
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('party')->nullable(); // customer, driver, store, platform
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->foreign('food_order_cancellation_id', 'fcfb_cancel_fk')
                ->references('id')
                ->on('food_order_cancellations')
                ->cascadeOnDelete();
        });

        Schema::create('food_compensations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('food_order_id');
            $table->uuid('food_order_cancellation_id')->nullable();
            $table->string('party'); // driver, store
            $table->uuid('party_id')->nullable();
            $table->decimal('amount', 12, 2)->default(0);
            $table->string('status')->default('pending'); // pending, credited, failed
            $table->string('remarks')->nullable();
            $table->timestamp('credited_at')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->foreign('food_order_id')->references('id')->on('food_orders')->cascadeOnDelete();
            $table->foreign('food_order_cancellation_id', 'fc_cancel_fk')
                ->references('id')
                ->on('food_order_cancellations')
                ->nullOnDelete();
        });

        Schema::table('food_orders', function (Blueprint $table) {
            if (! Schema::hasColumn('food_orders', 'cancellation_stage')) {
                $table->string('cancellation_stage')->nullable()->after('cancelled_at');
            }
            if (! Schema::hasColumn('food_orders', 'cancellation_reason_code')) {
                $table->string('cancellation_reason_code')->nullable()->after('cancellation_stage');
            }
        });

        $this->seedDefaultPolicyAndReasons();
    }

    public function down(): void
    {
        Schema::dropIfExists('food_compensations');
        Schema::dropIfExists('food_cancellation_fee_breakdowns');
        Schema::dropIfExists('food_order_cancellations');
        Schema::dropIfExists('food_cancellation_reasons');
        Schema::dropIfExists('food_cancellation_fee_rules');
        Schema::dropIfExists('food_cancellation_policies');

        Schema::table('food_orders', function (Blueprint $table) {
            if (Schema::hasColumn('food_orders', 'cancellation_reason_code')) {
                $table->dropColumn('cancellation_reason_code');
            }
            if (Schema::hasColumn('food_orders', 'cancellation_stage')) {
                $table->dropColumn('cancellation_stage');
            }
        });
    }

    private function seedDefaultPolicyAndReasons(): void
    {
        $policyId = (string) Str::uuid();
        $now = now();

        DB::table('food_cancellation_policies')->insert([
            'id' => $policyId,
            'name' => 'Default Food Cancellation Policy',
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
            'meta' => json_encode(['source' => 'prd_v1']),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $rules = [
            // stage, cancelled_by, fee_type, fee_value, delivery_refund_pct, warning_key, sort
            ['pending_payment', 'user', 'percent', 0, 100, 'free_cancel', 10],
            ['placed', 'user', 'percent', 0, 100, 'free_cancel', 20],
            ['store_accepted', 'user', 'percent', 8, 100, 'accepted_warning', 30],
            ['preparing', 'user', 'percent', 25, 100, 'preparing_warning', 40],
            ['ready_for_pickup', 'user', 'percent', 40, 50, 'ready_warning', 50],
            ['driver_assigned', 'user', 'percent', 55, 0, 'driver_assigned_warning', 60],
            ['driver_arrived_restaurant', 'user', 'percent', 65, 0, 'driver_arrived_warning', 70],
            ['picked_up', 'user', 'percent', 100, 0, 'picked_up_block', 80],
            ['placed', 'store', 'percent', 0, 100, null, 90],
            ['store_accepted', 'store', 'percent', 0, 100, null, 100],
            ['preparing', 'store', 'percent', 0, 100, null, 110],
            ['ready_for_pickup', 'store', 'percent', 0, 100, null, 120],
            ['driver_assigned', 'store', 'percent', 0, 100, null, 130],
            ['driver_assigned', 'driver', 'percent', 0, 100, null, 140],
            ['driver_arrived_restaurant', 'driver', 'percent', 0, 100, null, 150],
            ['picked_up', 'driver', 'percent', 0, 0, 'failed_delivery', 160],
            ['placed', 'auto', 'percent', 0, 100, null, 170],
            ['pending_payment', 'auto', 'percent', 0, 100, null, 180],
        ];

        foreach ($rules as [$stage, $by, $type, $value, $deliveryPct, $warning, $sort]) {
            DB::table('food_cancellation_fee_rules')->insert([
                'id' => (string) Str::uuid(),
                'food_cancellation_policy_id' => $policyId,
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
            ['store_oos', 'restaurant', 'Out of stock', 'store_oos', false, 10],
            ['store_kitchen', 'restaurant', 'Kitchen issue', 'store_kitchen', false, 20],
            ['store_closed', 'restaurant', 'Store closed', 'store_closed', false, 30],
            ['store_power', 'restaurant', 'Power / equipment failure', 'store_power', false, 40],
            ['store_high_demand', 'restaurant', 'Too many orders', 'store_high_demand', false, 50],
            ['store_fraud', 'restaurant', 'Suspected fraud', 'store_fraud', true, 60],
            ['store_other', 'restaurant', 'Other', 'store_other', true, 70],
            ['drv_vehicle', 'driver', 'Vehicle issue', 'drv_vehicle', false, 10],
            ['drv_find_store', 'driver', 'Could not find restaurant', 'drv_find_store', false, 20],
            ['drv_store_delay', 'driver', 'Restaurant delay', 'drv_store_delay', false, 30],
            ['drv_cust_unreachable', 'driver', 'Customer unreachable', 'drv_cust_unreachable', false, 40],
            ['drv_wrong_address', 'driver', 'Wrong address', 'drv_wrong_address', false, 50],
            ['drv_accident', 'driver', 'Accident / emergency', 'drv_accident', true, 60],
            ['drv_other', 'driver', 'Other', 'drv_other', true, 70],
            ['sys_unpaid', 'system', 'Payment timeout', 'sys_unpaid', false, 10],
            ['sys_unaccepted', 'system', 'Restaurant did not accept', 'sys_unaccepted', false, 20],
            ['admin_override', 'admin', 'Support override', 'admin_override', true, 10],
        ];

        foreach ($reasons as [$code, $actor, $label, $tag, $note, $sort]) {
            DB::table('food_cancellation_reasons')->insert([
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
