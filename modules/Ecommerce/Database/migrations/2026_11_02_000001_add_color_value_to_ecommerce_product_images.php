<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A photo can say which colour it shows ("Black", "White"). The customer apps and website then show that colour's
 * photos when the colour is chosen. Stored as the colour's text rather than a variant id: a colour has several sizes,
 * and variants are regenerated when options are edited, but the colour value is what the customer picks.
 * Null = shared by every colour (size chart, packaging, lifestyle shot).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ecommerce_product_images', function (Blueprint $table) {
            $table->string('color_value', 60)->nullable()->after('ecommerce_product_variant_id');
        });
    }

    public function down(): void
    {
        Schema::table('ecommerce_product_images', function (Blueprint $table) {
            $table->dropColumn('color_value');
        });
    }
};
