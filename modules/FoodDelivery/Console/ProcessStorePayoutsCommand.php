<?php

namespace Modules\FoodDelivery\Console;

use Illuminate\Console\Command;
use Modules\FoodDelivery\Services\StorePayoutService;

/**
 * @group Food-Command-Process-Store-Payouts
 *
 * Cron/ops: create pending store payout batches when the schedule is not manual
 * and branches meet the configured minimum threshold.
 */
class ProcessStorePayoutsCommand extends Command
{
    protected $signature = 'food-delivery:process-store-payouts';

    protected $description = 'Create pending payout batches for branches that meet the minimum threshold';

    /** Run scheduled payout batch creation via StorePayoutService. */
    public function handle(StorePayoutService $payouts): int
    {
        $schedule = $payouts->payoutSchedule();

        if ($schedule === 'manual') {
            $this->warn('Payout schedule is set to manual. Skipping auto batch creation.');

            return self::SUCCESS;
        }

        $result = $payouts->processScheduledBatches();

        $this->info("Created {$result['created']} payout batch(es). Skipped {$result['skipped']} branch(es).");

        return self::SUCCESS;
    }
}
