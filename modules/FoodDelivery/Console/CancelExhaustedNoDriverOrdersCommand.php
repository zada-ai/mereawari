<?php

namespace Modules\FoodDelivery\Console;

use Illuminate\Console\Command;
use Modules\FoodDelivery\Services\FoodCancellationService;

/**
 * @group Food-Command-Cancel-Exhausted-No-Driver
 *
 * Cron: auto-cancel ready orders after no-driver search was exhausted and the hold elapsed.
 */
class CancelExhaustedNoDriverOrdersCommand extends Command
{
    protected $signature = 'food-delivery:cancel-exhausted-no-driver';

    protected $description = 'Auto-cancel food orders held after exhausted driver search once the hold window elapses';

    /** Cancel hold-expired exhausted no-driver orders via FoodCancellationService. */
    public function handle(FoodCancellationService $cancellations): int
    {
        $cancelled = $cancellations->cancelExhaustedNoDriverOrders();

        $this->info("Cancelled {$cancelled} exhausted no-driver food order(s).");

        return self::SUCCESS;
    }
}
