<?php

use App\Base\Constants\Setting\Settings;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seeds the driver navigation-option settings (In-App Navigation, Google
 * Maps) so the generic customization-settings toggle endpoint — which only
 * updates existing rows, never creates them — has something to act on, and
 * so the mandatory-one-enabled validation (NavigationOptionsValidator)
 * always has real values to read.
 *
 * Existing `enable_vase_map` installs are left untouched (insert-if-missing
 * only): we must never silently reset an admin's current Waze setting. The
 * two new keys default to enabled ('1'), which reproduces today's behavior —
 * both were always implicitly available with no setting of their own before
 * this migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $defaults = [
            Settings::ENABLE_IN_APP_NAVIGATION => '1',
            Settings::ENABLE_GOOGLE_MAP_NAVIGATION => '1',
        ];

        foreach ($defaults as $name => $value) {
            $exists = DB::table('settings')
                ->where('category', 'customization_settings')
                ->where('name', $name)
                ->exists();

            if (! $exists) {
                DB::table('settings')->insert([
                    'name' => $name,
                    'category' => 'customization_settings',
                    'value' => $value,
                    'field' => 'select',
                    'option_value' => '{"yes":1,"no":0}',
                    'group_name' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        DB::table('settings')
            ->where('category', 'customization_settings')
            ->whereIn('name', [
                Settings::ENABLE_IN_APP_NAVIGATION,
                Settings::ENABLE_GOOGLE_MAP_NAVIGATION,
            ])
            ->delete();
    }
};
