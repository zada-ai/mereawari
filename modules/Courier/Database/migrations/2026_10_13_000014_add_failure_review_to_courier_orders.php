<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** An admin's decision on a failed/cancelled job where the driver turned up but the automatic rules paid no call-out fee. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courier_orders', 'failure_review_status')) {
            Schema::table('courier_orders', function (Blueprint $table) {
                $table->string('failure_review_status', 20)->nullable()->index(); // approved | dismissed
                $table->unsignedBigInteger('failure_reviewed_by')->nullable();
                $table->timestamp('failure_reviewed_at')->nullable();
                $table->string('failure_review_note', 255)->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_orders', 'failure_review_status')) {
            Schema::table('courier_orders', fn (Blueprint $t) => $t->dropIndex(['failure_review_status']));
            Schema::table('courier_orders', fn (Blueprint $t) => $t->dropColumn(['failure_review_status', 'failure_reviewed_by', 'failure_reviewed_at', 'failure_review_note']));
        }
    }
};
