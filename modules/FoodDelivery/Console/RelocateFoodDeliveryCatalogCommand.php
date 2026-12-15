<?php

namespace Modules\FoodDelivery\Console;

use Illuminate\Console\Command;
use Modules\FoodDelivery\Database\Seeders\FoodDeliveryCatalogDemoSeeder;

/**
 * @group Food-Command-Relocate-Demo-Catalog
 *
 * Ops helper: move existing FDEMO-* demo restaurants to a lat/lng/city cluster
 * by forwarding options to food-delivery:seed-catalog --relocate.
 */
class RelocateFoodDeliveryCatalogCommand extends Command
{
    protected $signature = 'food-delivery:relocate-demo-catalog
                            {--lat= : Base latitude for the demo restaurant cluster}
                            {--lng= : Base longitude for the demo restaurant cluster}
                            {--city= : City name for demo stores}
                            {--address= : Address prefix for demo stores}
                            {--radius= : Delivery radius in km (default: 15)}';

    protected $description = 'Move existing FDEMO-* demo restaurants to a configurable city location';

    /** Delegate relocate to food-delivery:seed-catalog with the same location options. */
    public function handle(): int
    {
        return $this->call('food-delivery:seed-catalog', array_filter([
            '--relocate' => true,
            '--lat' => $this->option('lat'),
            '--lng' => $this->option('lng'),
            '--city' => $this->option('city'),
            '--address' => $this->option('address'),
            '--radius' => $this->option('radius'),
        ], fn ($value) => $value !== null && $value !== false));
    }
}
