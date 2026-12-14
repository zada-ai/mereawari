<?php

namespace Modules\Pharmacy\Console;

use Illuminate\Console\Command;
use Modules\Pharmacy\Services\PharmacyOrderService;

/**
 * @group Pharmacy-Command-Cancel-Unaccepted-Orders
 *
 * Cron: auto-cancel placed orders the store did not accept within the configured timeout.
 */
class CancelUnacceptedPharmacyOrdersCommand extends Command
{
    protected $signature = 'pharmacy:cancel-unaccepted-orders';

    protected $description = 'Auto-cancel placed pharmacy orders that were not accepted within the configured timeout';

    public function handle(PharmacyOrderService $orders): int
    {
        $cancelled = $orders->cancelExpiredPlacedOrders();

        $this->info("Cancelled {$cancelled} unaccepted pharmacy order(s).");

        return self::SUCCESS;
    }
}
