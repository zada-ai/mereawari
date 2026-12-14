<?php

namespace Modules\Pharmacy\Console;

use Illuminate\Console\Command;
use Modules\Pharmacy\Services\PharmacyCancellationService;

/**
 * @group Pharmacy-Command-Cancel-Exhausted-No-Driver
 *
 * Cron: auto-cancel ready orders after no-driver search was exhausted and the hold elapsed.
 */
class CancelExhaustedNoDriverPharmacyOrdersCommand extends Command
{
    protected $signature = 'pharmacy:cancel-exhausted-no-driver';

    protected $description = 'Auto-cancel pharmacy orders held after exhausted driver search once the hold window elapses';

    public function handle(PharmacyCancellationService $cancellations): int
    {
        $cancelled = $cancellations->cancelExhaustedNoDriverOrders();

        $this->info("Cancelled {$cancelled} exhausted no-driver pharmacy order(s).");

        return self::SUCCESS;
    }
}
