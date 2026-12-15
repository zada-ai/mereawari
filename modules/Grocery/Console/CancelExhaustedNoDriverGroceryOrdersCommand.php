<?php

namespace Modules\Grocery\Console;

use Illuminate\Console\Command;
use Modules\Grocery\Services\GroceryCancellationService;

/**
 * @group Grocery-Command-Cancel-Exhausted-No-Driver
 *
 * Cron: auto-cancel ready orders after no-driver search was exhausted and the hold elapsed.
 */
class CancelExhaustedNoDriverGroceryOrdersCommand extends Command
{
    protected $signature = 'grocery:cancel-exhausted-no-driver';

    protected $description = 'Auto-cancel grocery orders held after exhausted driver search once the hold window elapses';

    public function handle(GroceryCancellationService $cancellations): int
    {
        $cancelled = $cancellations->cancelExhaustedNoDriverOrders();

        $this->info("Cancelled {$cancelled} exhausted no-driver grocery order(s).");

        return self::SUCCESS;
    }
}
