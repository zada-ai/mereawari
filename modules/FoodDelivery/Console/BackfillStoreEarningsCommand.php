<?php

namespace Modules\FoodDelivery\Console;

use Illuminate\Console\Command;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Services\StoreEarningsService;

/**
 * @group Food-Command-Backfill-Store-Earnings
 *
 * Ops/migration: finalize settlement amounts on completed non-POS orders for
 * one store (--store) or all stores.
 */
class BackfillStoreEarningsCommand extends Command
{
    protected $signature = 'food-delivery:backfill-store-earnings {--store= : Food store ID to backfill}';

    protected $description = 'Finalize settlement amounts on completed non-POS food orders';

    /** Backfill store earnings for the optional store ID or every store. */
    public function handle(StoreEarningsService $earnings): int
    {
        $storeId = $this->option('store');
        $total = 0;

        $query = FoodStore::query()->orderBy('id');

        if ($storeId) {
            $query->where('id', $storeId);
        }

        $query->chunkById(25, function ($stores) use ($earnings, &$total) {
            foreach ($stores as $store) {
                $count = $earnings->backfillStore($store);
                $total += $count;
                $this->line("Store #{$store->id} ({$store->name}): {$count} orders finalized.");
            }
        });

        $this->info("Backfill complete. {$total} orders updated.");

        return self::SUCCESS;
    }
}
