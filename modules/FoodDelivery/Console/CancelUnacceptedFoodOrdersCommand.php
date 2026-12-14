<?php

namespace Modules\FoodDelivery\Console;

use Illuminate\Console\Command;
use Modules\FoodDelivery\Services\FoodOrderService;

/**
 * @group Food-Command-Cancel-Unaccepted-Orders
 *
 * Cron: auto-cancel placed orders the store did not accept within the configured timeout.
 */
class CancelUnacceptedFoodOrdersCommand extends Command
{
    protected $signature = 'food-delivery:cancel-unaccepted-orders';

    protected $description = 'Auto-cancel placed food orders that were not accepted within the configured timeout';

    /** Cancel expired placed orders via FoodOrderService. */
    public function handle(FoodOrderService $orders): int
    {
        $cancelled = $orders->cancelExpiredPlacedOrders();

        $this->info("Cancelled {$cancelled} unaccepted food order(s).");

        return self::SUCCESS;
    }
}
