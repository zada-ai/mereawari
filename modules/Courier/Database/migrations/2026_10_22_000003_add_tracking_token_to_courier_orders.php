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
        // The secret in a shareable tracking link (/track/{token}). Anyone holding it sees the status
        // timeline of that one job, so it is long and random.
        Schema::table('courier_orders', function (Blueprint $table) {
            $table->string('tracking_token', 40)->nullable()->unique()->after('order_no');
        });

        // Jobs that already exist get one too, so their customers can share a link as well.
        DB::table('courier_orders')->whereNull('tracking_token')->orderBy('created_at')->select('id')->get()
            ->each(fn ($row) => DB::table('courier_orders')->where('id', $row->id)->update(['tracking_token' => Str::random(32)]));
    }

    public function down(): void
    {
        Schema::table('courier_orders', function (Blueprint $table) {
            $table->dropUnique(['tracking_token']);
            $table->dropColumn('tracking_token');
        });
    }
};
