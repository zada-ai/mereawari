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
        if (! Schema::hasTable('food_store_payout_methods')) {
            Schema::create('food_store_payout_methods', function (Blueprint $table) {
                $table->id();
                $table->string('method_name');
                $table->boolean('active')->default(true);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('food_store_payout_method_fields')) {
            Schema::create('food_store_payout_method_fields', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('food_store_payout_method_id');
                $table->string('input_field_name');
                $table->string('placeholder')->nullable();
                $table->boolean('is_required')->default(false);
                $table->string('input_field_type')->default('text');
                $table->timestamps();

                $table->foreign('food_store_payout_method_id', 'fd_payout_method_fields_method_fk')
                    ->references('id')
                    ->on('food_store_payout_methods')
                    ->cascadeOnDelete();
            });
        }

        if (! Schema::hasTable('food_store_payout_infos')) {
            Schema::create('food_store_payout_infos', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedBigInteger('food_store_id');
                $table->unsignedBigInteger('food_store_payout_method_id');
                $table->unsignedBigInteger('food_store_payout_method_field_id');
                $table->string('value')->nullable();
                $table->timestamps();

                $table->foreign('food_store_id', 'fd_payout_infos_store_fk')
                    ->references('id')
                    ->on('food_stores')
                    ->cascadeOnDelete();
                $table->foreign('food_store_payout_method_id', 'fd_payout_infos_method_fk')
                    ->references('id')
                    ->on('food_store_payout_methods')
                    ->cascadeOnDelete();
                $table->foreign('food_store_payout_method_field_id', 'fd_payout_infos_field_fk')
                    ->references('id')
                    ->on('food_store_payout_method_fields')
                    ->cascadeOnDelete();

                $table->unique(
                    ['food_store_id', 'food_store_payout_method_id', 'food_store_payout_method_field_id'],
                    'fd_payout_info_unique'
                );
            });
        }

        if (! Schema::hasColumn('food_stores', 'food_store_payout_method_id')) {
            Schema::table('food_stores', function (Blueprint $table) {
                $table->unsignedBigInteger('food_store_payout_method_id')->nullable()->after('payout_upi_id');
                $table->foreign('food_store_payout_method_id', 'food_stores_payout_method_fk')
                    ->references('id')
                    ->on('food_store_payout_methods')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('food_store_payouts', 'payout_snapshot')) {
            Schema::table('food_store_payouts', function (Blueprint $table) {
                $table->json('payout_snapshot')->nullable()->after('notes');
            });
        }

        $this->seedDefaultMethodAndMigrateLegacyData();
    }

    public function down(): void
    {
        if (Schema::hasColumn('food_store_payouts', 'payout_snapshot')) {
            Schema::table('food_store_payouts', function (Blueprint $table) {
                $table->dropColumn('payout_snapshot');
            });
        }

        if (Schema::hasColumn('food_stores', 'food_store_payout_method_id')) {
            Schema::table('food_stores', function (Blueprint $table) {
                $table->dropForeign('food_stores_payout_method_fk');
                $table->dropColumn('food_store_payout_method_id');
            });
        }

        Schema::dropIfExists('food_store_payout_infos');
        Schema::dropIfExists('food_store_payout_method_fields');
        Schema::dropIfExists('food_store_payout_methods');
    }

    private function seedDefaultMethodAndMigrateLegacyData(): void
    {
        if (DB::table('food_store_payout_methods')->where('method_name', 'bank_transfer')->exists()) {
            return;
        }

        $now = now();
        $methodId = DB::table('food_store_payout_methods')->insertGetId([
            'method_name' => 'bank_transfer',
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $fieldDefinitions = [
            ['input_field_name' => 'account_holder_name', 'placeholder' => 'Account holder name', 'is_required' => true, 'input_field_type' => 'text'],
            ['input_field_name' => 'account_number', 'placeholder' => 'Account number', 'is_required' => true, 'input_field_type' => 'text'],
            ['input_field_name' => 'ifsc_code', 'placeholder' => 'IFSC code', 'is_required' => true, 'input_field_type' => 'text'],
            ['input_field_name' => 'upi_id', 'placeholder' => 'UPI ID (optional)', 'is_required' => false, 'input_field_type' => 'text'],
        ];

        $fieldIds = [];
        foreach ($fieldDefinitions as $definition) {
            $fieldIds[$definition['input_field_name']] = DB::table('food_store_payout_method_fields')->insertGetId([
                'food_store_payout_method_id' => $methodId,
                'input_field_name' => $definition['input_field_name'],
                'placeholder' => $definition['placeholder'],
                'is_required' => $definition['is_required'],
                'input_field_type' => $definition['input_field_type'],
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! Schema::hasColumn('food_stores', 'payout_account_name')) {
            return;
        }

        $stores = DB::table('food_stores')
            ->where(function ($query) {
                $query->whereNotNull('payout_account_name')
                    ->orWhereNotNull('payout_account_number')
                    ->orWhereNotNull('payout_ifsc_code')
                    ->orWhereNotNull('payout_upi_id');
            })
            ->get(['id', 'payout_account_name', 'payout_account_number', 'payout_ifsc_code', 'payout_upi_id']);

        $legacyMap = [
            'account_holder_name' => 'payout_account_name',
            'account_number' => 'payout_account_number',
            'ifsc_code' => 'payout_ifsc_code',
            'upi_id' => 'payout_upi_id',
        ];

        foreach ($stores as $store) {
            $hasAnyValue = false;

            foreach ($legacyMap as $fieldName => $column) {
                $value = $store->{$column} ?? null;
                if (! filled($value)) {
                    continue;
                }

                $hasAnyValue = true;
                DB::table('food_store_payout_infos')->insert([
                    'id' => (string) Str::uuid(),
                    'food_store_id' => $store->id,
                    'food_store_payout_method_id' => $methodId,
                    'food_store_payout_method_field_id' => $fieldIds[$fieldName],
                    'value' => $value,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            if ($hasAnyValue) {
                DB::table('food_stores')
                    ->where('id', $store->id)
                    ->update(['food_store_payout_method_id' => $methodId]);
            }
        }
    }
};
