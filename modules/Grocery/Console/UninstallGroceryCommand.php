<?php

namespace Modules\Grocery\Console;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Grocery\Database\Seeders\GroceryMobileAppModuleSeeder;

/**
 * @group Grocery-Command-Uninstall
 *
 * Ops: roll back Grocery migrations, remove addon settings/mobile module seed
 * data, and delete Inertia page wrappers (use --force to skip confirm).
 */
class UninstallGroceryCommand extends Command
{
    protected $signature = 'grocery:uninstall {--force : Run without confirmation}';

    protected $description = 'Disable and remove Grocery addon settings (rollback module migrations)';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Uninstall Grocery addon? This disables the module.', false)) {
            $this->warn('Uninstall cancelled.');

            return self::FAILURE;
        }

        $this->info('Rolling back Grocery migrations...');
        Artisan::call('migrate:rollback', ['--path' => 'modules/Grocery/Database/migrations', '--force' => true]);
        $this->line(trim(Artisan::output()));

        GroceryMobileAppModuleSeeder::remove();

        if (Schema::hasTable('settings')) {
            $names = array_merge(
                ['grocery-delivery-addon'],
                \Modules\Grocery\Config\Settings::keys()
            );

            DB::table('settings')->whereIn('name', array_unique($names))->delete();
            DB::table('settings')->where('category', 'grocery_settings')->delete();
            Setting::clearSettingsCache();
        }

        $wrapperDir = base_path('resources/js/Pages/grocery-delivery');
        if (is_dir($wrapperDir)) {
            $this->deleteDirectory($wrapperDir);
            $this->line('Removed Inertia page wrappers: resources/js/Pages/grocery-delivery/');
        }

        Storage::disk('local')->deleteDirectory('uploads/grocery');

        $this->newLine();
        $this->info('Grocery addon uninstalled.');
        $this->warn('To fully remove files: delete modules/Grocery/ and remove provider from bootstrap/providers.php');

        return self::SUCCESS;
    }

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
