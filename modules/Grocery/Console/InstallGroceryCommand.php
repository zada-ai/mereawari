<?php

namespace Modules\Grocery\Console;

use Illuminate\Console\Command;
use Modules\Grocery\Database\Seeders\GroceryMobileAppModuleSeeder;
use Modules\Grocery\Database\Seeders\GroceryNeededDocumentsSeeder;
use Modules\Grocery\Database\Seeders\GroceryRoleSeeder;
use Modules\Grocery\Database\Seeders\GrocerySettingsSeeder;

/**
 * @group Grocery-Command-Install
 *
 * Install/ops: migrate Grocery, seed settings/roles/documents/mobile module
 * (use --force to skip confirm).
 */
class InstallGroceryCommand extends Command
{
    protected $signature = 'grocery:install {--force : Run without confirmation}';

    protected $description = 'Install the Grocery addon (migrate, seed settings and enable module)';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Install Grocery addon?', true)) {
            $this->warn('Installation cancelled.');

            return self::FAILURE;
        }

        $this->info('Running Grocery migrations...');
        $this->call('migrate', ['--path' => 'modules/Grocery/Database/migrations', '--force' => true]);
        $this->call('migrate', ['--path' => 'database/migrations', '--force' => true]);

        $this->info('Seeding Grocery settings...');
        $this->call('db:seed', ['--class' => GrocerySettingsSeeder::class, '--force' => true]);

        $this->info('Seeding Grocery role and default documents...');
        $this->call('db:seed', ['--class' => GroceryRoleSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => GroceryNeededDocumentsSeeder::class, '--force' => true]);

        $this->info('Seeding Grocery mobile app module...');
        $this->call('db:seed', ['--class' => GroceryMobileAppModuleSeeder::class, '--force' => true]);

        $hotFile = public_path('hot');
        if (is_file($hotFile)) {
            @unlink($hotFile);
            $this->line('Removed stale public/hot (use npm run build, or run npm run dev while developing).');
        }

        $this->newLine();
        $this->info('Grocery addon installed successfully.');
        $this->line('Admin dashboard: /grocery-delivery/admin/dashboard');
        $this->line('API status: GET /api/v1/grocery/status');
        $this->warn('Run: npm run build  (then hard-refresh the browser)');

        return self::SUCCESS;
    }
}
