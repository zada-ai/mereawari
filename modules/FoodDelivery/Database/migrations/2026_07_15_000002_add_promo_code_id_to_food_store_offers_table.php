<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_store_offers')) {
            return;
        }

        Schema::table('food_store_offers', function (Blueprint $table) {
            if (! Schema::hasColumn('food_store_offers', 'food_promo_code_id')) {
                $table->unsignedBigInteger('food_promo_code_id')->nullable()->after('food_store_id');
                $table->foreign('food_promo_code_id', 'food_store_offers_promo_fk')
                    ->references('id')
                    ->on('food_promo_codes')
                    ->nullOnDelete();
            }
        });

        // Legacy offers without a linked promo are hidden until a promo is attached.
        DB::table('food_store_offers')
            ->whereNull('food_promo_code_id')
            ->update(['active' => false]);
    }

    public function down(): void
    {
        if (! Schema::hasTable('food_store_offers')) {
            return;
        }

        Schema::table('food_store_offers', function (Blueprint $table) {
            if (Schema::hasColumn('food_store_offers', 'food_promo_code_id')) {
                $table->dropForeign('food_store_offers_promo_fk');
                $table->dropColumn('food_promo_code_id');
            }
        });
    }
};
