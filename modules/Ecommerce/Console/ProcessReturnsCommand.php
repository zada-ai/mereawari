<?php

namespace Modules\Ecommerce\Console;

use Illuminate\Console\Command;
use Modules\Ecommerce\Services\EcommerceReturnService;
use Modules\Ecommerce\Services\EcommerceSellerLedgerService;

/**
 * @group Ecommerce-Command-Process-Returns
 *
 * Silence is an answer: approves change-of-mind returns the seller never answered and releases the refund for parcels
 * the seller never inspected. Also posts any seller sale credit a delivery callback missed.
 */
class ProcessReturnsCommand extends Command
{
    protected $signature = 'ecommerce:process-returns';

    protected $description = 'Apply return deadlines (auto-approve, auto-release) and backfill missed seller credits';

    public function handle(EcommerceReturnService $returns, EcommerceSellerLedgerService $ledger): int
    {
        if ((int) get_settings(config('ecommerce.setting_key', 'ecommerce-addon')) !== 1) {
            return self::SUCCESS;
        }

        $moved = $returns->processDue();
        $credited = $ledger->backfillSales();
        $this->info("Moved {$moved} return(s), posted {$credited} missed sale credit(s).");

        return self::SUCCESS;
    }
}
