<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ecommerce_carts', 'promo_code')) {
            Schema::table('ecommerce_carts', function (Blueprint $table) {
                // The coupon the customer applied in the cart; checkout starts from it.
                $table->string('promo_code', 50)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ecommerce_carts', 'promo_code')) {
            Schema::table('ecommerce_carts', function (Blueprint $table) {
                $table->dropColumn('promo_code');
            });
        }
    }
};
