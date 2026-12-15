<?php

namespace Modules\Pharmacy\Console;

use Illuminate\Console\Command;
use Modules\Pharmacy\Database\Seeders\PharmacyMobileAppModuleSeeder;
use Modules\Pharmacy\Database\Seeders\PharmacyNeededDocumentsSeeder;
use Modules\Pharmacy\Database\Seeders\PharmacyRoleSeeder;
use Modules\Pharmacy\Database\Seeders\PharmacySettingsSeeder;

/**
 * @group Pharmacy-Command-Install
 *
 * Install/ops: migrate Pharmacy, seed settings/roles/documents/mobile module
 * (use --force to skip confirm).
 */
class InstallPharmacyCommand extends Command
{
    protected $signature = 'pharmacy:install {--force : Run without confirmation}';

    protected $description = 'Install the Pharmacy addon (migrate, seed settings and enable module)';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Install Pharmacy addon?', true)) {
            $this->warn('Installation cancelled.');

            return self::FAILURE;
        }

        $this->info('Running Pharmacy migrations...');
        $this->call('migrate', ['--path' => 'modules/Pharmacy/Database/migrations', '--force' => true]);
        $this->call('migrate', ['--path' => 'database/migrations', '--force' => true]);

        $this->info('Seeding Pharmacy settings...');
        $this->call('db:seed', ['--class' => PharmacySettingsSeeder::class, '--force' => true]);

        $this->info('Seeding Pharmacy role and default documents...');
        $this->call('db:seed', ['--class' => PharmacyRoleSeeder::class, '--force' => true]);
        $this->call('db:seed', ['--class' => PharmacyNeededDocumentsSeeder::class, '--force' => true]);

        $this->info('Seeding Pharmacy mobile app module...');
        $this->call('db:seed', ['--class' => PharmacyMobileAppModuleSeeder::class, '--force' => true]);

        $hotFile = public_path('hot');
        if (is_file($hotFile)) {
            @unlink($hotFile);
            $this->line('Removed stale public/hot (use npm run build, or run npm run dev while developing).');
        }

        $this->newLine();
        $this->info('Pharmacy addon installed successfully.');
        $this->line('Admin dashboard: /pharmacy-delivery/admin/dashboard');
        $this->line('API status: GET /api/v1/pharmacy/status');
        $this->warn('Run: npm run build  (then hard-refresh the browser)');

        return self::SUCCESS;
    }
}
