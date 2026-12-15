<?php

namespace Database\Seeders;

use App\Models\Admin\LandingPage;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Fills the landing CMS legal pages (privacy, terms, compliance) from the default text that
 * the single landing seeders put in landing_quicklinks. Only empty translations are filled,
 * so running it again never overwrites what an admin has edited.
 */
class LandingPagesSeeder extends Seeder
{
    private const TITLES = ['privacy' => 'Privacy Policy', 'terms' => 'Terms & Conditions', 'compliance' => 'Compliance'];

    public function run(): void
    {
        if (! Schema::hasTable('landing_quicklinks') || ! Schema::hasTable('landing_pages')) {
            return;
        }

        $quickLinks = DB::table('landing_quicklinks')->get();

        foreach (self::TITLES as $slug => $defaultTitle) {
            $page = LandingPage::firstOrCreate(['slug' => $slug], ['is_active' => true]);

            foreach ($quickLinks as $row) {
                $locale = strtolower((string) $row->locale);
                $body = $row->{$slug} ?? null;

                if ($locale === '' || $body === null || trim(strip_tags($body)) === '') {
                    continue;
                }

                $existing = $page->translations()->where('locale', $locale)->first();

                if ($existing && trim(strip_tags((string) $existing->body)) !== '') {
                    continue;
                }

                $page->translations()->updateOrCreate(['locale' => $locale], [
                    'title' => trim((string) ($row->{$slug . '_title'} ?? '')) ?: $defaultTitle,
                    'body' => $body,
                ]);
            }
        }
    }
}
