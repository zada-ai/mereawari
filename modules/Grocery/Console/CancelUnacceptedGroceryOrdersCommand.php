<?php

namespace Modules\Grocery\Console;

use Illuminate\Console\Command;
use Modules\Grocery\Services\GroceryOrderService;

/**
 * @group Grocery-Command-Cancel-Unaccepted-Orders
 *
 * Cron: auto-cancel placed orders the store did not accept within the configured timeout.
 */
class CancelUnacceptedGroceryOrdersCommand extends Command
{
    protected $signature = 'grocery:cancel-unaccepted-orders';

    protected $description = 'Auto-cancel placed grocery orders that were not accepted within the configured timeout';

    public function handle(GroceryOrderService $orders): int
    {
        $cancelled = $orders->cancelExpiredPlacedOrders();

        $this->info("Cancelled {$cancelled} unaccepted grocery order(s).");

        return self::SUCCESS;
    }
}
