<?php

namespace Modules\FoodDelivery\Console;

use Illuminate\Console\Command;
use Modules\FoodDelivery\Database\Seeders\FoodDeliveryCatalogDemoSeeder;
use Modules\FoodDelivery\Database\Seeders\FoodDeliveryUserWebDemoSeeder;
use Modules\FoodDelivery\Models\FoodStore;

/**
 * @group Food-Command-Seed-Catalog
 *
 * Dev/ops: seed (or relocate) demo cuisines, FDEMO-* restaurants, menus, and
 * related user-web/order demo data for local and staging testing.
 */
class SeedFoodDeliveryCatalogCommand extends Command
{
    protected $signature = 'food-delivery:seed-catalog
                            {--images= : Folder with cuisines/, stores/logos/, stores/banners/, menu-items/ subfolders}
                            {--count= : Number of demo restaurants to create (default: store_count in demo-catalog.json)}
                            {--fresh : Delete previously seeded FDEMO-* restaurants before seeding}
                            {--lat= : Base latitude for the demo restaurant cluster}
                            {--lng= : Base longitude for the demo restaurant cluster}
                            {--city= : City name for demo stores}
                            {--address= : Address prefix for demo stores (e.g. MG Road)}
                            {--radius= : Delivery radius in km for demo stores (default: 15)}
                            {--relocate : Move existing FDEMO-* stores to the base location without re-seeding}';

    protected $description = 'Seed demo cuisines, restaurants, and menu items for food delivery testing';

    /** Seed the demo catalog, or relocate existing FDEMO-* stores when --relocate is set. */
    public function handle(): int
    {
        if ((int) get_settings('food-delivery-addon') !== 1) {
            $this->error('Food Delivery addon is not enabled. Run: php artisan food-delivery:install');

            return self::FAILURE;
        }

        $imagesPath = $this->option('images') ?: env('FOOD_DEMO_IMAGES_PATH');
        $seeder = new FoodDeliveryCatalogDemoSeeder($imagesPath);
        $seeder->setBaseLocationOverride($this->baseLocationOptions());

        if ($this->option('relocate')) {
            return $this->relocateOnly($seeder);
        }

        $summary = $seeder->imageSummary();

        if ($summary['path']) {
            $this->info('Using images from: '.$summary['path']);
            $this->line(sprintf(
                'Found: %d cuisine, %d logos, %d banners, %d menu item images',
                $summary['cuisines'],
                $summary['store_logos'],
                $summary['store_banners'],
                $summary['menu_items']
            ));
        } else {
            $this->warn('No images folder found — seeding without photos.');
            $this->line('Add images under modules/FoodDelivery/Database/Seeders/data/food-demo-images/ or pass --images=/your/folder');
        }

        if ($this->option('fresh')) {
            $this->warn('Removing previous FDEMO-* catalog restaurants…');
        }

        $storeCount = $this->option('count') !== null ? (int) $this->option('count') : 0;
        $this->line('Target demo restaurants: '.($storeCount > 0 ? $storeCount : 'from demo-catalog.json store_count'));
        $this->printBaseLocation($seeder->resolveBaseLocation());

        $before = FoodStore::query()->where('approve', true)->where('active', true)->count();

        $seeder->run((bool) $this->option('fresh'), $storeCount);

        $this->call('db:seed', [
            '--class' => FoodDeliveryUserWebDemoSeeder::class,
            '--force' => true,
        ]);

        $this->call('db:seed', [
            '--class' => \Modules\FoodDelivery\Database\Seeders\FoodDeliveryOrderDemoSeeder::class,
            '--force' => true,
        ]);

        $after = FoodStore::query()->where('approve', true)->where('active', true)->count();

        $this->newLine();
        $this->info('Food delivery catalog demo seeded successfully.');
        $this->line('Active approved restaurants: '.$after.' (was '.$before.')');
        $this->line('Browse: /food-delivery/restaurants');
        $this->line('Restaurant portal: /food-delivery/store/login');
        $this->line('Demo store owner: '.FoodDeliveryCatalogDemoSeeder::DEMO_OWNER_EMAIL.' / password');
        $this->line('Tip: allow location in the browser or set your test coordinates near the base location above.');

        return self::SUCCESS;
    }

    /** Move existing FDEMO-* stores to the resolved base location without re-seeding. */
    private function relocateOnly(FoodDeliveryCatalogDemoSeeder $seeder): int
    {
        $base = $seeder->resolveBaseLocation();
        $this->printBaseLocation($base);

        $count = $seeder->relocateDemoStores($base);

        if ($count === 0) {
            $this->warn('No FDEMO-* restaurants found. Run without --relocate to seed first.');

            return self::FAILURE;
        }

        $this->newLine();
        $this->info("Relocated {$count} demo restaurants to the base location.");
        $this->line('Browse: /food-delivery/restaurants');
        $this->line('Tip: allow location in the browser or set your test coordinates near the base location above.');

        return self::SUCCESS;
    }

    /**
     * CLI location overrides passed through to the catalog seeder.
     *
     * @return array<string, mixed>
     */
    private function baseLocationOptions(): array
    {
        $options = [];

        if ($this->option('lat') !== null && $this->option('lng') !== null) {
            $options['latitude'] = $this->option('lat');
            $options['longitude'] = $this->option('lng');
        }

        if ($this->option('city') !== null) {
            $options['city'] = $this->option('city');
        }

        if ($this->option('address') !== null) {
            $options['address_prefix'] = $this->option('address');
        }

        if ($this->option('radius') !== null) {
            $options['delivery_radius_km'] = $this->option('radius');
        }

        return $options;
    }

    /**
     * Print the demo cluster city, coordinates, and delivery radius.
     *
     * @param  array{latitude: float, longitude: float, city: string, address_prefix: string, delivery_radius_km: float}  $base
     */
    private function printBaseLocation(array $base): void
    {
        $this->line(sprintf(
            'Demo cluster: %s (%.6f, %.6f) — delivery radius %s km',
            $base['city'],
            $base['latitude'],
            $base['longitude'],
            $base['delivery_radius_km']
        ));
    }
}
