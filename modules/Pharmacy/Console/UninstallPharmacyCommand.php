<?php

namespace Modules\Pharmacy\Console;

use App\Models\Setting;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Pharmacy\Database\Seeders\PharmacyMobileAppModuleSeeder;

/**
 * @group Pharmacy-Command-Uninstall
 *
 * Ops: roll back Pharmacy migrations, remove addon settings/mobile module seed
 * data, and delete Inertia page wrappers (use --force to skip confirm).
 */
class UninstallPharmacyCommand extends Command
{
    protected $signature = 'pharmacy:uninstall {--force : Run without confirmation}';

    protected $description = 'Disable and remove Pharmacy addon settings (rollback module migrations)';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Uninstall Pharmacy addon? This disables the module.', false)) {
            $this->warn('Uninstall cancelled.');

            return self::FAILURE;
        }

        $this->info('Rolling back Pharmacy migrations...');
        Artisan::call('migrate:rollback', ['--path' => 'modules/Pharmacy/Database/migrations', '--force' => true]);
        $this->line(trim(Artisan::output()));

        PharmacyMobileAppModuleSeeder::remove();

        if (Schema::hasTable('settings')) {
            $names = array_merge(
                ['pharmacy-delivery-addon'],
                \Modules\Pharmacy\Config\Settings::keys()
            );

            DB::table('settings')->whereIn('name', array_unique($names))->delete();
            DB::table('settings')->where('category', 'pharmacy_settings')->delete();
            Setting::clearSettingsCache();
        }

        $wrapperDir = base_path('resources/js/Pages/pharmacy-delivery');
        if (is_dir($wrapperDir)) {
            $this->deleteDirectory($wrapperDir);
            $this->line('Removed Inertia page wrappers: resources/js/Pages/pharmacy-delivery/');
        }

        Storage::disk('local')->deleteDirectory('uploads/pharmacy');

        $this->newLine();
        $this->info('Pharmacy addon uninstalled.');
        $this->warn('To fully remove files: delete modules/Pharmacy/ and remove provider from bootstrap/providers.php');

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
