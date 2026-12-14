<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\FoodDelivery\Config\Settings;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('driver_cod_balances', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('driver_id')->unique();
            $table->unsignedInteger('city_id')->nullable();
            $table->decimal('outstanding_amount', 12, 2)->default(0);
            $table->decimal('lifetime_collected', 12, 2)->default(0);
            $table->decimal('lifetime_remitted', 12, 2)->default(0);
            $table->timestamp('last_cod_at')->nullable();
            $table->timestamp('last_settlement_at')->nullable();
            $table->timestamp('cod_blocked_at')->nullable();
            $table->timestamps();

            $table->index('outstanding_amount', 'dcb_outstanding_idx');
            $table->index('cod_blocked_at', 'dcb_blocked_idx');
        });

        Schema::create('driver_settlements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('reference_no')->unique();
            $table->unsignedInteger('driver_id');
            $table->decimal('amount', 12, 2);
            $table->string('method', 40);
            $table->string('status', 30)->default('pending');
            $table->timestamp('period_from')->nullable();
            $table->timestamp('period_to')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->unsignedInteger('verified_by')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->string('rejected_reason')->nullable();
            $table->text('admin_notes')->nullable();
            $table->text('driver_notes')->nullable();
            $table->string('external_ref')->nullable();
            $table->string('attachment_path')->nullable();
            $table->string('idempotency_key')->nullable()->unique();
            $table->timestamps();

            $table->index(['status', 'submitted_at'], 'ds_status_submitted_idx');
            $table->index(['driver_id', 'status'], 'ds_driver_status_idx');
        });

        Schema::create('driver_cash_ledger', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('driver_id');
            $table->uuid('food_order_id')->nullable();
            $table->uuid('request_id')->nullable();
            $table->uuid('settlement_id')->nullable();
            $table->string('entry_type', 40);
            $table->string('direction', 30);
            $table->decimal('amount', 12, 2);
            $table->string('currency', 10)->nullable();
            $table->decimal('balance_after', 12, 2)->default(0);
            $table->string('idempotency_key')->unique();
            $table->json('meta')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            $table->index(['driver_id', 'created_at'], 'dcl_driver_created_idx');
            $table->index('food_order_id', 'dcl_order_idx');
            $table->index('settlement_id', 'dcl_settlement_idx');
            $table->index('entry_type', 'dcl_entry_type_idx');
        });

        Schema::create('settlement_transactions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('settlement_id');
            $table->decimal('amount', 12, 2);
            $table->string('method', 40);
            $table->string('external_ref')->nullable();
            $table->json('meta')->nullable();
            $table->timestamps();

            $table->index('settlement_id', 'st_settlement_idx');
        });

        Schema::create('settlement_adjustments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->unsignedInteger('driver_id');
            $table->uuid('settlement_id')->nullable();
            $table->decimal('amount', 12, 2);
            $table->string('reason_code', 60);
            $table->text('notes')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->uuid('ledger_id')->nullable();
            $table->timestamps();

            $table->index('driver_id', 'sa_driver_idx');
        });

        Schema::create('settlement_logs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->uuid('settlement_id')->nullable();
            $table->unsignedInteger('driver_id');
            $table->string('action', 60);
            $table->string('actor_type', 30)->nullable();
            $table->unsignedInteger('actor_id')->nullable();
            $table->json('payload')->nullable();
            $table->timestamps();

            $table->index(['driver_id', 'created_at'], 'sl_driver_created_idx');
            $table->index('settlement_id', 'sl_settlement_idx');
        });

        if (Schema::hasTable('settings')) {
            $now = now();
            $seeds = [
                'food_cod_settlement_enabled' => ['1', 'select', '{"yes":1,"no":0}'],
                'food_cod_outstanding_limit' => ['2000', 'text', null],
                'food_cod_settlement_cycle' => ['weekly', 'select', '{"daily":"daily","weekly":"weekly"}'],
                'food_cod_reminder_hours' => ['24', 'text', null],
                'food_cod_auto_wallet_deduct' => ['0', 'select', '{"yes":1,"no":0}'],
                'food_cod_block_on_limit' => ['1', 'select', '{"yes":1,"no":0}'],
                'food_cod_credit_earnings_to_wallet' => ['0', 'select', '{"yes":1,"no":0}'],
            ];

            foreach ($seeds as $name => [$value, $field, $optionValue]) {
                $exists = DB::table('settings')->where('name', $name)->exists();
                if ($exists) {
                    continue;
                }

                DB::table('settings')->insert([
                    'name' => $name,
                    'field' => $field,
                    'value' => $value,
                    'option_value' => $optionValue,
                    'category' => Settings::CATEGORY,
                    'group_name' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('settlement_logs');
        Schema::dropIfExists('settlement_adjustments');
        Schema::dropIfExists('settlement_transactions');
        Schema::dropIfExists('driver_cash_ledger');
        Schema::dropIfExists('driver_settlements');
        Schema::dropIfExists('driver_cod_balances');

        if (Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('name', [
                'food_cod_settlement_enabled',
                'food_cod_outstanding_limit',
                'food_cod_settlement_cycle',
                'food_cod_reminder_hours',
                'food_cod_auto_wallet_deduct',
                'food_cod_block_on_limit',
                'food_cod_credit_earnings_to_wallet',
            ])->delete();
        }
    }
};
