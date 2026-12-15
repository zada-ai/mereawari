<?php

use App\Models\ThirdPartySetting;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('third_party_settings')) {
            return;
        }

        // Clean failed inserts that left an empty UUID primary key.
        DB::table('third_party_settings')->where('id', '')->delete();

        foreach ([
            ['name' => 'mapbox_secret_key', 'value' => ''],
            ['name' => 'map_provider_v2_enabled', 'value' => '1'],
        ] as $row) {
            $existing = ThirdPartySetting::query()
                ->where('module', 'map')
                ->where('name', $row['name'])
                ->first();

            if ($existing) {
                continue;
            }

            // Prefer model create so UuidModel assigns id; fall back to explicit UUID.
            try {
                ThirdPartySetting::create([
                    'name' => $row['name'],
                    'value' => $row['value'],
                    'module' => 'map',
                ]);
            } catch (\Throwable) {
                DB::table('third_party_settings')->insert([
                    'id' => (string) Str::uuid(),
                    'name' => $row['name'],
                    'value' => $row['value'],
                    'module' => 'map',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('third_party_settings')) {
            return;
        }

        DB::table('third_party_settings')
            ->where('module', 'map')
            ->whereIn('name', ['mapbox_secret_key', 'map_provider_v2_enabled'])
            ->delete();
    }
};
