<?php

namespace Modules\Pharmacy\Console;

use Illuminate\Console\Command;
use Modules\Pharmacy\Services\StorePayoutService;

/**
 * @group Pharmacy-Command-Process-Store-Payouts
 *
 * Cron/ops: create pending store payout batches when the schedule is not manual
 * and branches meet the configured minimum threshold.
 */
class ProcessPharmacyStorePayoutsCommand extends Command
{
    protected $signature = 'pharmacy:process-store-payouts';

    protected $description = 'Create pending payout batches for branches that meet the minimum threshold';

    public function handle(StorePayoutService $payouts): int
    {
        if ($payouts->payoutSchedule() === 'manual') {
            $this->warn('Payout schedule is set to manual. Skipping auto batch creation.');

            return self::SUCCESS;
        }

        $result = $payouts->processScheduledBatches();

        $this->info("Created {$result['created']} payout batch(es). Skipped {$result['skipped']} branch(es).");

        return self::SUCCESS;
    }
}
