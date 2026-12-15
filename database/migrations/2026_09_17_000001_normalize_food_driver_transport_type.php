<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "Food" is being removed as a driver-selectable transport_type value
 * (driver signup now only offers taxi/delivery/both) — normalize any driver
 * who already selected it to "delivery" so they don't lose Food/Grocery/
 * Pharmacy delivery-module eligibility, which currently keys off
 * transport_type. Not "both": a driver who chose "Food" explicitly did not
 * choose "Taxi" alongside it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('drivers') && Schema::hasColumn('drivers', 'transport_type')) {
            DB::table('drivers')
                ->whereRaw('LOWER(transport_type) = ?', ['food'])
                ->update(['transport_type' => 'delivery']);
        }
    }

    public function down(): void
    {
        // Irreversible by design — we can't recover which drivers originally
        // chose "food" once merged into "delivery".
    }
};
