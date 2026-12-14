<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * pharmacy_stores.active was force-set to false at branch creation and no admin
 * control ever exposed a way to flip it back — StorePortalContext requires
 * both approve AND active before Orders/POS/Dashboard unlock in the store
 * portal, so every branch an admin approved stayed permanently locked out
 * despite showing "Approved". One-time backfill: any branch already marked
 * approved is exactly what an admin intended to be live, so activate it too.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('pharmacy_stores')) {
            return;
        }

        DB::table('pharmacy_stores')
            ->where('approve', true)
            ->where('active', false)
            ->update(['active' => true]);
    }

    public function down(): void
    {
        // Not reversible — we can't tell which of these rows were already
        // active for a legitimate reason vs. backfilled by this migration.
    }
};
