<?php

namespace Modules\Ecommerce\Console;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Ecommerce\Database\Seeders\EcommerceMobileAppModuleSeeder;

/**
 * @group Ecommerce-Command-Uninstall
 *
 * Ops: roll back Ecommerce migrations, remove addon settings/mobile module seed
 * data, and delete Inertia page wrappers (use --force to skip confirm).
 */
class UninstallEcommerceCommand extends Command
{
    protected $signature = 'ecommerce:uninstall {--force : Run without confirmation}';

    protected $description = 'Disable and remove Ecommerce addon settings (rollback module migrations)';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Uninstall Ecommerce addon? This disables the module.', false)) {
            $this->warn('Uninstall cancelled.');

            return self::FAILURE;
        }

        $this->info('Rolling back Ecommerce migrations...');
        Artisan::call('migrate:rollback', ['--path' => 'modules/Ecommerce/Database/migrations', '--force' => true]);
        $this->line(trim(Artisan::output()));

        EcommerceMobileAppModuleSeeder::remove();

        if (Schema::hasTable('settings')) {
            $names = array_merge(
                ['ecommerce-addon'],
                \Modules\Ecommerce\Config\Settings::keys()
            );

            DB::table('settings')->whereIn('name', array_unique($names))->delete();
            DB::table('settings')->where('category', 'ecommerce_settings')->delete();
            Setting::clearSettingsCache();
        }

        $wrapperDir = base_path('resources/js/Pages/ecommerce');
        if (is_dir($wrapperDir)) {
            $this->deleteDirectory($wrapperDir);
            $this->line('Removed Inertia page wrappers: resources/js/Pages/ecommerce/');
        }

        Storage::disk('local')->deleteDirectory('uploads/ecommerce');

        $this->newLine();
        $this->info('Ecommerce addon uninstalled.');
        $this->warn('To fully remove files: delete modules/Ecommerce/ and remove provider from bootstrap/providers.php');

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
