<?php

namespace Modules\FoodDelivery\Console;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\FoodDelivery\Database\Seeders\FoodDeliveryMobileAppModuleSeeder;

/**
 * @group Food-Command-Uninstall
 *
 * Ops: roll back Food Delivery migrations, remove addon settings/mobile module
 * seed data, and delete Inertia page wrappers (use --force to skip confirm).
 */
class UninstallFoodDeliveryCommand extends Command
{
    protected $signature = 'food-delivery:uninstall {--force : Run without confirmation}';

    protected $description = 'Disable and remove Food Delivery addon settings (rollback module migrations)';

    /** Confirm (unless --force), then uninstall migrations, settings, and wrappers. */
    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Uninstall Food Delivery addon? This disables the module.', false)) {
            $this->warn('Uninstall cancelled.');

            return self::FAILURE;
        }

        $this->info('Rolling back Food Delivery migrations...');
        Artisan::call('migrate:rollback', [
            '--path' => 'modules/FoodDelivery/Database/migrations',
            '--force' => true,
        ]);
        $this->line(trim(Artisan::output()));

        FoodDeliveryMobileAppModuleSeeder::remove();

        if (Schema::hasTable('settings')) {
            $names = array_merge(
                ['food-delivery-addon', 'service_tax_for_food', 'admin_commission_for_store', 'admin_commission_type_for_store'],
                \Modules\FoodDelivery\Config\Settings::keys()
            );

            DB::table('settings')->whereIn('name', array_unique($names))->delete();
            DB::table('settings')->where('category', 'food_delivery_settings')->delete();
            Setting::clearSettingsCache();
        }

        $wrapperDir = base_path('resources/js/Pages/food-delivery');
        if (is_dir($wrapperDir)) {
            $this->deleteDirectory($wrapperDir);
            $this->line('Removed Inertia page wrappers: resources/js/Pages/food-delivery/');
        }

        Storage::disk('local')->deleteDirectory('uploads/food/cuisines');

        $this->newLine();
        $this->info('Food Delivery addon uninstalled.');
        $this->warn('To fully remove files: delete modules/FoodDelivery/ and remove provider from bootstrap/providers.php');

        return self::SUCCESS;
    }

    /** Recursively delete a directory tree used for Inertia wrappers cleanup. */
    private function deleteDirectory(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }

        $items = scandir($dir) ?: [];
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $dir.DIRECTORY_SEPARATOR.$item;
            if (is_dir($path)) {
                $this->deleteDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($dir);
    }
}
