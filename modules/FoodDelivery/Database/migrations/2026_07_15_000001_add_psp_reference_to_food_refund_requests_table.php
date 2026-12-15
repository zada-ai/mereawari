<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('food_refund_requests')) {
            return;
        }

        if (! Schema::hasColumn('food_refund_requests', 'psp_reference')) {
            Schema::table('food_refund_requests', function (Blueprint $table) {
                $table->string('psp_reference', 191)->nullable()->after('admin_notes');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('food_refund_requests')) {
            return;
        }

        if (Schema::hasColumn('food_refund_requests', 'psp_reference')) {
            Schema::table('food_refund_requests', function (Blueprint $table) {
                $table->dropColumn('psp_reference');
            });
        }
    }
};
