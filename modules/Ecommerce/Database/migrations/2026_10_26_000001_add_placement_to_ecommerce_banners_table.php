<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ecommerce_banners', 'placement')) {
            Schema::table('ecommerce_banners', function (Blueprint $table) {
                // hero = the carousel at the top of the marketplace home; promo = the wide strip lower on the page.
                $table->string('placement', 16)->default('hero')->after('link_target');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ecommerce_banners', 'placement')) {
            Schema::table('ecommerce_banners', function (Blueprint $table) {
                $table->dropColumn('placement');
            });
        }
    }
};
