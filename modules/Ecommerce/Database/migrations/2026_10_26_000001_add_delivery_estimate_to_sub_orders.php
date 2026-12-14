<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecommerce_sub_orders', function (Blueprint $table) {
            // When the customer is told this package should arrive. Re-worked at each stage (confirmed, packed, courier
            // on the way); the first promise is kept so a delay can be shown as "was ... now ...".
            $table->timestamp('estimated_delivery_at')->nullable();
            $table->timestamp('original_estimate_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('ecommerce_sub_orders', fn (Blueprint $t) => $t->dropColumn(['estimated_delivery_at', 'original_estimate_at']));
    }
};
