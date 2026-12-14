<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $row = DB::table('landing_sections')->where('key', 'theme')->first();

        $sectionId = $row->id ?? DB::table('landing_sections')->insertGetId([
            'key' => 'theme',
            'is_active' => true,
            'sort_order' => 9999,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (blank($row?->settings)) {
            DB::table('landing_sections')->where('id', $sectionId)->update([
                'settings' => json_encode(['primary' => '#0d9488', 'secondary' => '#f97316', 'accent' => '#facc15']),
            ]);
        }

        // Fresh teal and coral palette for the existing header and footer colour settings, but only
        // where they still hold the original navy so nothing an admin chose is overwritten.
        $palette = [
            'single_landing_header_bg_color' => '#0f766e',
            'single_landing_header_text_color' => '#0f172a',
            'single_landing_header_active_text_color' => '#0d9488',
            'single_landing_footer_bg_color' => '#134e4a',
            'single_landing_footer_text_color' => '#ffffff',
        ];

        foreach ($palette as $name => $value) {
            DB::table('settings')
                ->where('name', $name)
                ->whereIn('value', ['#101435', '#ffff', '#fffff', '#100a64'])
                ->update(['value' => $value]);
        }
    }

    public function down(): void
    {
        DB::table('landing_sections')->where('key', 'theme')->delete();
    }
};
