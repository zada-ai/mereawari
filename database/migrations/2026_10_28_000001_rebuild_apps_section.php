<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $now = now();
        $rows = Schema::hasTable('single_landing_page') ? DB::table('single_landing_page')->get() : collect();
        $en = $rows->first(fn ($row) => strtolower($row->locale) === 'en') ?? $rows->first();

        $row = DB::table('landing_sections')->where('key', 'apps')->first();

        $sectionId = $row->id ?? DB::table('landing_sections')->insertGetId([
            'key' => 'apps',
            'is_active' => true,
            'sort_order' => 9999,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // Only an empty section is filled, so later edits are never overwritten.
        if (DB::table('landing_section_translations')->where('landing_section_id', $sectionId)->exists()) {
            return;
        }

        // The French, Arabic and Spanish rows of the old form had the Apple and Android links swapped,
        // so the links come from the English row and are shared by every language.
        DB::table('landing_sections')->where('id', $sectionId)->update([
            'settings' => json_encode([
                'user_ios' => $en->download_user_link_apple ?? '',
                'user_android' => $en->download_user_link_android ?? '',
                'driver_ios' => $en->download_driver_link_apple ?? '',
                'driver_android' => $en->download_driver_link_android ?? '',
                'image_main' => $en->download_img1 ?? '',
                'image_second' => $en->download_img2 ?? '',
            ]),
        ]);

        $texts = [
            'en' => ['Download our app now', 'Customer app', 'Delivery partner app'],
            'es' => ['Descarga nuestra app ahora', 'App para clientes', 'App para repartidores'],
            'fr' => ['Téléchargez notre application', 'Application client', 'Application livreur'],
            'ar' => ['حمّل تطبيقنا الآن', 'تطبيق العملاء', 'تطبيق شركاء التوصيل'],
        ];

        foreach ($texts as $locale => [$title, $userLabel, $driverLabel]) {
            $page = $rows->first(fn ($candidate) => strtolower($candidate->locale) === $locale);

            DB::table('landing_section_translations')->insert([
                'landing_section_id' => $sectionId,
                'locale' => $locale,
                'title' => $title,
                'subtitle' => trim(strip_tags((string) ($page->download_para ?? ''))) ?: null,
                'extra' => json_encode(['user_label' => $userLabel, 'driver_label' => $driverLabel], JSON_UNESCAPED_UNICODE),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Edits are kept; the old copy remains in single_landing_page.
    }
};
