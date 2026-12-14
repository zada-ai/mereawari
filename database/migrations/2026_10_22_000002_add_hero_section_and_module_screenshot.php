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
            // Phone screenshot shown in the module showcase.
            $table->string('screenshot')->nullable()->after('image');
        });

        $this->seedHero();
    }

    public function down(): void
    {
        DB::table('landing_sections')->where('key', 'hero')->delete();

        Schema::table('landing_modules', function (Blueprint $table) {
            $table->dropColumn('screenshot');
        });
    }

    /** The hero becomes an editable section; its phone images are taken from the old hero fields. */
    private function seedHero(): void
    {
        $now = now();
        $settings = json_encode(['vendor_url' => '', 'rider_url' => '', 'screen_style' => 'mockup']);

        // On a fresh install the first landing migration has already created an empty hero row.
        $existing = DB::table('landing_sections')->where('key', 'hero')->first();

        if ($existing) {
            if (DB::table('landing_section_translations')->where('landing_section_id', $existing->id)->exists()) {
                return;
            }

            DB::table('landing_sections')->where('id', $existing->id)->update(['settings' => $settings]);
            $sectionId = $existing->id;
        } else {
            $sectionId = DB::table('landing_sections')->insertGetId([
                'key' => 'hero',
                'is_active' => true,
                'sort_order' => 0,
                'settings' => $settings,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('landing_section_translations')->insert([
            'landing_section_id' => $sectionId,
            'locale' => 'en',
            'title' => 'Everything you need, delivered to your door',
            'subtitle' => 'Rides, food, groceries and medicines in one app. Order in minutes and track it in real time.',
            'extra' => json_encode([
                'cta_primary' => 'Order now',
                'cta_vendor' => 'Join as a vendor',
                'cta_rider' => 'Become a delivery partner',
            ]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $page = Schema::hasTable('single_landing_page') ? DB::table('single_landing_page')->orderBy('created_at')->first() : null;
        $position = 0;

        foreach (['hero_img_1', 'hero_img_2', 'hero_img_3', 'hero_img_4', 'hero_img_5'] as $column) {
            $image = $page->{$column} ?? null;

            if (! $image) {
                continue;
            }

            DB::table('landing_items')->insert([
                'landing_section_id' => $sectionId,
                'sort_order' => $position++,
                'is_active' => true,
                'image' => $image,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
