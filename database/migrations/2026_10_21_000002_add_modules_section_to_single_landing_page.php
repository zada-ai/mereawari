<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('single_landing_page', function (Blueprint $table) {
            // Heading, intro and "coming soon" badge of the modules section; null falls back to English.
            $table->string('modules_title')->nullable()->after('hero_img_5');
            $table->text('modules_para')->nullable()->after('modules_title');
            $table->string('modules_coming_soon')->nullable()->after('modules_para');
        });
    }

    public function down(): void
    {
        Schema::table('single_landing_page', function (Blueprint $table) {
            $table->dropColumn(['modules_title', 'modules_para', 'modules_coming_soon']);
        });
    }
};
