<?php

namespace App\Console\Commands;

use App\Support\LandingImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class OptimizeLandingImages extends Command
{
    protected $signature = 'landing:optimize-images {--width=1200 : Widest an image may be} {--quality=82} {--dry-run : Only show what would change}';

    protected $description = 'Shrink the images used on the landing page (WebP copies; originals are kept) and point the page at them';

    /** [table, column] pairs that hold a single image file name. */
    private const TARGETS = [
        ['landing_items', 'image'],
        ['landing_modules', 'image'],
        ['landing_modules', 'screenshot'],
        ['single_landing_page', 'hero_img_1'], ['single_landing_page', 'hero_img_2'], ['single_landing_page', 'hero_img_3'],
        ['single_landing_page', 'hero_img_4'], ['single_landing_page', 'hero_img_5'],
        ['single_landing_page', 'adv_box1_img'], ['single_landing_page', 'adv_box2_img'], ['single_landing_page', 'adv_box3_img'],
        ['single_landing_page', 'adv_box4_img'], ['single_landing_page', 'adv_box5_img'],
        ['single_landing_page', 'app_user_img'], ['single_landing_page', 'app_driver_img'],
        ['single_landing_page', 'why_choose_img'], ['single_landing_page', 'about_img'], ['single_landing_page', 'ceo_img'],
        ['single_landing_page', 'download_img1'], ['single_landing_page', 'download_img2'], ['single_landing_page', 'contact_img'],
    ];

    public function handle(): int
    {
        if (! function_exists('imagewebp')) {
            $this->error('The PHP GD extension with WebP support is required.');

            return self::FAILURE;
        }

        $width = (int) $this->option('width');
        $quality = (int) $this->option('quality');
        $dry = (bool) $this->option('dry-run');
        $before = 0;
        $after = 0;
        $done = [];
        $rows = [];

        foreach (self::TARGETS as [$table, $column]) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, $column)) {
                continue;
            }

            foreach (DB::table($table)->whereNotNull($column)->where($column, '!=', '')->pluck($column)->unique() as $file) {
                if (isset($done[$file])) {
                    $new = $done[$file];
                } else {
                    $path = LandingImage::path($file);

                    if (! is_file($path)) {
                        continue;
                    }

                    $new = $dry ? $file : LandingImage::optimize($file, $width, $quality);
                    $done[$file] = $new;

                    if (! $dry && $new !== $file) {
                        $before += filesize($path);
                        $after += filesize(LandingImage::path($new));
                        $rows[] = [$file, $new, round(filesize($path) / 1024) . ' KB', round(filesize(LandingImage::path($new)) / 1024) . ' KB'];
                    } elseif ($dry) {
                        $kb = round(filesize($path) / 1024);
                        $rows[] = [$file, '(dry run)', $kb . ' KB', '-'];
                    }
                }

                if (! $dry && $new !== $file) {
                    DB::table($table)->where($column, $file)->update([$column => $new]);
                }
            }
        }

        $this->table(['From', 'To', 'Before', 'After'], $rows);

        if (! $dry) {
            $this->info(sprintf('Saved %s of %s.', $this->kb($before - $after), $this->kb($before)));
        }

        return self::SUCCESS;
    }

    private function kb(int $bytes): string
    {
        return number_format($bytes / 1024) . ' KB';
    }
}
