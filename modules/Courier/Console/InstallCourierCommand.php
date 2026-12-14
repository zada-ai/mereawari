<?php

namespace Modules\Courier\Console;

use Illuminate\Console\Command;
use Modules\Courier\Database\Seeders\CourierDefaultsSeeder;
use Modules\Courier\Database\Seeders\CourierMobileAppModuleSeeder;
use Modules\Courier\Database\Seeders\CourierSettingsSeeder;

/**
 * @group Courier-Command-Install
 *
 * Install/ops: migrate Courier and seed settings (use --force to skip confirm).
 */
class InstallCourierCommand extends Command
{
    protected $signature = 'courier:install {--force : Run without confirmation}';

    protected $description = 'Install the Courier addon (migrate and seed settings)';

    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Install Courier addon?', true)) {
            $this->warn('Installation cancelled.');

            return self::FAILURE;
        }

        $this->info('Running Courier migrations...');
        $this->call('migrate', ['--path' => 'modules/Courier/Database/migrations', '--force' => true]);

        $this->info('Seeding Courier settings...');
        $this->call('db:seed', ['--class' => CourierSettingsSeeder::class, '--force' => true]);

        $this->info('Seeding starter size tiers and pricing rule (only if none exist)...');
        $this->call('db:seed', ['--class' => CourierDefaultsSeeder::class, '--force' => true]);

        $this->info('Registering Courier in the customer app service list...');
        $this->call('db:seed', ['--class' => CourierMobileAppModuleSeeder::class, '--force' => true]);

        $this->info('Courier addon installed. Review pricing at /courier/admin/pricing.');
        $this->line('Admin dashboard: /courier/admin/dashboard');

        return self::SUCCESS;
    }
}
