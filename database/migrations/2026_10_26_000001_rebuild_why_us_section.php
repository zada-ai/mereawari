<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $page = Schema::hasTable('single_landing_page')
            ? (DB::table('single_landing_page')->where('locale', 'en')->first() ?? DB::table('single_landing_page')->orderBy('created_at')->first())
            : null;

        $row = DB::table('landing_sections')->where('key', 'why_us')->first();

        $sectionId = $row->id ?? DB::table('landing_sections')->insertGetId([
            'key' => 'why_us',
            'is_active' => true,
            'sort_order' => 9999,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Fill only an empty section, so later edits are never overwritten.
        if (DB::table('landing_section_translations')->where('landing_section_id', $sectionId)->exists()) {
            return;
        }

        // Keep the existing phone picture; the old copy was written as if selling an app template
        // ("easy installation", "monthly updates"), so it is replaced with customer-facing reasons.
        DB::table('landing_sections')->where('id', $sectionId)->update([
            'settings' => json_encode(['why_image' => $page->why_choose_img ?? '']),
        ]);

        DB::table('landing_section_translations')->insert([
            'landing_section_id' => $sectionId,
            'locale' => 'en',
            'title' => 'Why choose Restart?',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $reasons = [
            ['Everything in one app', 'Rides, food, groceries and medicines from a single account, so you never have to juggle apps.'],
            ['Local stores, quick delivery', 'Order from shops and restaurants near you and get it delivered in minutes, not hours.'],
            ['Clear prices, no surprises', 'See the full price before you confirm, and pay online or in cash where it is offered.'],
            ['Help when you need it', 'Friendly support from the app whenever something goes wrong with an order or a ride.'],
        ];

        foreach ($reasons as $position => [$title, $text]) {
            $itemId = DB::table('landing_items')->insertGetId([
                'landing_section_id' => $sectionId,
                'sort_order' => $position,
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('landing_item_translations')->insert([
                'landing_item_id' => $itemId,
                'locale' => 'en',
                'title' => $title,
                'text' => $text,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Content edits are kept; the old copy remains in single_landing_page.
    }
};
