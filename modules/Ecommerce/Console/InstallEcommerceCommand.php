<?php

namespace Modules\Ecommerce\Console;

use Illuminate\Console\Command;
use Modules\Ecommerce\Database\Seeders\EcommerceMobileAppModuleSeeder;
use Modules\Ecommerce\Database\Seeders\EcommerceNeededDocumentsSeeder;
use Modules\Ecommerce\Database\Seeders\EcommerceRoleSeeder;
use Modules\Ecommerce\Database\Seeders\EcommerceSettingsSeeder;

/**
 * @group Ecommerce-Command-Install
 *
 * Install/ops: migrate Ecommerce, seed settings/roles/documents/mobile module
 * (use --force to skip confirm).
 */
class InstallEcommerceCommand extends Command
{
    protected $signature = 'ecommerce:install {--force : Run without confirmation}';

    protected $description = 'Install the Ecommerce addon (migrate, seed settings and enable module)';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Install Ecommerce addon?', true)) {
            $this->warn('Installation cancelled.');

            return self::FAILURE;
        }

        $this->info('Running Ecommerce migrations...');
        $this->call('migrate', ['--path' => 'modules/Ecommerce/Database/migrations', '--force' => true]);
        $this->call('migrate', ['--path' => 'database/migrations', '--force' => true]);

        $this->info('Seeding Ecommerce settings...');
        $this->call('db:seed', ['--class' => EcommerceSettingsSeeder::class, '--force' => true]);

        $this->info('Seeding Ecommerce role and default documents...');
        $this->call('db:seed', ['--class' => EcommerceRoleSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => EcommerceNeededDocumentsSeeder::class, '--force' => true]);

        $this->info('Seeding Ecommerce mobile app module...');
        $this->call('db:seed', ['--class' => EcommerceMobileAppModuleSeeder::class, '--force' => true]);

        $hotFile = public_path('hot');
        if (is_file($hotFile)) {
            @unlink($hotFile);
            $this->line('Removed stale public/hot (use npm run build, or run npm run dev while developing).');
        }

        $this->newLine();
        $this->info('Ecommerce addon installed successfully.');
        $this->line('Admin dashboard: /ecommerce/admin/dashboard');
        $this->line('API status: GET /api/v1/ecommerce/status');
        $this->warn('Run: npm run build  (then hard-refresh the browser)');

        return self::SUCCESS;
    }
}
