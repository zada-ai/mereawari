<?php

namespace Modules\FoodDelivery\Console;

use Illuminate\Console\Command;
use Modules\FoodDelivery\Database\Seeders\FoodDeliveryMobileAppModuleSeeder;
use Modules\FoodDelivery\Database\Seeders\FoodDeliveryNeededDocumentsSeeder;
use Modules\FoodDelivery\Database\Seeders\FoodDeliveryRoleSeeder;
use Modules\FoodDelivery\Database\Seeders\FoodDeliverySettingsSeeder;

/**
 * @group Food-Command-Install
 *
 * Install/ops: migrate Food Delivery, seed settings/roles/documents/mobile module,
 * and install store-portal wrappers (use --force to skip confirm).
 */
class InstallFoodDeliveryCommand extends Command
{
    protected $signature = 'food-delivery:install {--force : Run without confirmation}';

    protected $description = 'Install the Food Delivery addon (migrate settings and enable module)';

    /** Confirm (unless --force), then migrate, seed, and install the store portal. */
    public function handle(): int
    {
        if (! $this->option('force') && ! $this->confirm('Install Food Delivery addon?', true)) {
            $this->warn('Installation cancelled.');

            return self::FAILURE;
        }

        $this->info('Running Food Delivery migrations...');
        $this->call('migrate', [
            '--path' => 'modules/FoodDelivery/Database/migrations',
            '--force' => true,
        ]);

        $this->info('Seeding Food Delivery settings...');
        $this->call('db:seed', [
            '--class' => FoodDeliverySettingsSeeder::class,
            '--force' => true,
        ]);

        $this->info('Seeding Food Delivery roles and default documents...');
        $this->call('db:seed', [
            '--class' => FoodDeliveryRoleSeeder::class,
            '--force' => true,
        ]);
        $this->call('db:seed', [
            '--class' => FoodDeliveryNeededDocumentsSeeder::class,
            '--force' => true,
        ]);

        $this->info('Seeding Food Delivery mobile app module...');
        $this->call('db:seed', [
            '--class' => FoodDeliveryMobileAppModuleSeeder::class,
            '--force' => true,
        ]);

        $this->call('food-delivery:install-store-portal', ['--force' => true]);

        $hotFile = public_path('hot');
        if (is_file($hotFile)) {
            @unlink($hotFile);
            $this->line('Removed stale public/hot (use npm run build, or run npm run dev while developing).');
        }

        $this->newLine();
        $this->info('Food Delivery addon installed successfully.');
        $this->line('Admin dashboard: /food-delivery/admin/dashboard');
        $this->line('Restaurant portal: /food-delivery/store/login');
        $this->line('API status: GET /api/v1/food/status');
        $this->warn('Run: npm run build  (then hard-refresh the browser)');

        return self::SUCCESS;
    }
}
