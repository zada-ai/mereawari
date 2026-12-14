<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('landing_modules', function (Blueprint $table) {
            // The uploaded screenshot already includes a phone, so it is shown without a CSS frame.
            $table->boolean('screenshot_is_mockup')->default(false)->after('screenshot');
        });

        $now = now();
        $row = DB::table('landing_sections')->where('key', 'seo')->first();

        $sectionId = $row->id ?? DB::table('landing_sections')->insertGetId([
            'key' => 'seo',
            'is_active' => true,
            'sort_order' => 9999,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        if (! DB::table('landing_section_translations')->where('landing_section_id', $sectionId)->exists()) {
            DB::table('landing_section_translations')->insert([
                'landing_section_id' => $sectionId,
                'locale' => 'en',
                'title' => 'Rides, food, groceries and medicines delivered',
                'subtitle' => 'Order food, groceries and medicines or book a ride in minutes, and track every delivery live.',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // Standalone sections sit after the page sections; keep them out of the page order gaps.
        $max = (int) DB::table('landing_sections')->where('sort_order', '<', 9999)->max('sort_order');
        DB::table('landing_sections')->where('id', $sectionId)->where('sort_order', 9999)->update(['sort_order' => $max + 1]);
    }

    public function down(): void
    {
        DB::table('landing_sections')->where('key', 'seo')->delete();

        Schema::table('landing_modules', function (Blueprint $table) {
            $table->dropColumn('screenshot_is_mockup');
        });
    }
};
