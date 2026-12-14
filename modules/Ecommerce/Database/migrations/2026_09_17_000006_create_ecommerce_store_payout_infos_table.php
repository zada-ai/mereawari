<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Ecommerce adopts Food's payout-method/field schema directly (food_store_payout_methods
 * /food_store_payout_method_fields have no Food-specific coupling — they're just a
 * reusable "what payout channels exist and what fields each needs" definition, already
 * managed under the existing Food admin screen). Only the per-store selected method +
 * filled values needs its own table, since that's keyed to ecommerce_stores specifically.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ecommerce_store_payout_infos')) {
            Schema::create('ecommerce_store_payout_infos', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->unsignedBigInteger('ecommerce_store_id');
                $table->unsignedBigInteger('food_store_payout_method_id');
                $table->unsignedBigInteger('food_store_payout_method_field_id');
                $table->string('value')->nullable();
                $table->timestamps();

                $table->foreign('ecommerce_store_id', 'ec_payout_infos_store_fk')
                    ->references('id')->on('ecommerce_stores')->cascadeOnDelete();
                $table->foreign('food_store_payout_method_id', 'ec_payout_infos_method_fk')
                    ->references('id')->on('food_store_payout_methods')->cascadeOnDelete();
                $table->foreign('food_store_payout_method_field_id', 'ec_payout_infos_field_fk')
                    ->references('id')->on('food_store_payout_method_fields')->cascadeOnDelete();

                $table->unique(
                    ['ecommerce_store_id', 'food_store_payout_method_id', 'food_store_payout_method_field_id'],
                    'ec_payout_info_unique'
                );
            });
        }

        if (! Schema::hasColumn('ecommerce_stores', 'food_store_payout_method_id')) {
            Schema::table('ecommerce_stores', function (Blueprint $table) {
                $table->unsignedBigInteger('food_store_payout_method_id')->nullable()->after('payout_upi_id');
                $table->foreign('food_store_payout_method_id', 'ecommerce_stores_payout_method_fk')
                    ->references('id')->on('food_store_payout_methods')->nullOnDelete();
            });
        }

        $this->migrateLegacyPayoutData();
    }

    public function down(): void
    {
        if (Schema::hasColumn('ecommerce_stores', 'food_store_payout_method_id')) {
            Schema::table('ecommerce_stores', function (Blueprint $table) {
                $table->dropForeign('ecommerce_stores_payout_method_fk');
                $table->dropColumn('food_store_payout_method_id');
            });
        }

        Schema::dropIfExists('ecommerce_store_payout_infos');
    }

    private function migrateLegacyPayoutData(): void
    {
        if (! Schema::hasColumn('ecommerce_stores', 'payout_account_name')) {
            return;
        }

        $methodId = DB::table('food_store_payout_methods')->where('method_name', 'bank_transfer')->value('id');
        if (! $methodId) {
            return;
        }

        $fieldIds = DB::table('food_store_payout_method_fields')
            ->where('food_store_payout_method_id', $methodId)
            ->pluck('id', 'input_field_name');

        $legacyMap = [
            'account_holder_name' => 'payout_account_name',
            'account_number' => 'payout_account_number',
            'ifsc_code' => 'payout_ifsc_code',
            'upi_id' => 'payout_upi_id',
        ];

        $stores = DB::table('ecommerce_stores')
            ->where(function ($query) {
                $query->whereNotNull('payout_account_name')
                    ->orWhereNotNull('payout_account_number')
                    ->orWhereNotNull('payout_ifsc_code')
                    ->orWhereNotNull('payout_upi_id');
            })
            ->get(['id', 'payout_account_name', 'payout_account_number', 'payout_ifsc_code', 'payout_upi_id']);

        $now = now();

        foreach ($stores as $store) {
            $hasAnyValue = false;

            foreach ($legacyMap as $fieldName => $column) {
                if (! isset($fieldIds[$fieldName])) {
                    continue;
                }

                $value = $store->{$column} ?? null;
                if (! filled($value)) {
                    continue;
                }

                $hasAnyValue = true;
                DB::table('ecommerce_store_payout_infos')->updateOrInsert(
                    [
                        'ecommerce_store_id' => $store->id,
                        'food_store_payout_method_id' => $methodId,
                        'food_store_payout_method_field_id' => $fieldIds[$fieldName],
                    ],
                    [
                        'id' => (string) Str::uuid(),
                        'value' => $value,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]
                );
            }

            if ($hasAnyValue) {
                DB::table('ecommerce_stores')->where('id', $store->id)->update(['food_store_payout_method_id' => $methodId]);
            }
        }
    }
};
