<?php

namespace Modules\Courier\Console;

use Illuminate\Console\Command;
use Modules\Courier\Services\CourierEarningsService;

/**
 * @group Courier-Command-Settle-Earnings
 *
 * Posts driver earnings / cash liability for completed jobs that were missed (safety net).
 */
class SettleCourierEarningsCommand extends Command
{
    protected $signature = 'courier:settle-pending';

    protected $description = 'Post driver earnings / cash owed for completed courier jobs, and refund customers of failed ones';

    public function handle(CourierEarningsService $earnings): int
    {
        $settled = $earnings->settlePending();
        $refunded = $earnings->refundFailedPending();
        $calloutPaid = $earnings->payCalloutPending();
        $payouts = app(\Modules\Courier\Services\CourierCodPayoutService::class)->payDue();
        $partial = app(\Modules\Courier\Services\CourierPartialRefundService::class)->compensatePending();
        $returns = app(\Modules\Courier\Services\CourierReturnService::class)->createPending();
        $this->info("Made {$returns} return job(s). Settled {$settled} courier job(s), refunded {$refunded} failed job(s), paid {$calloutPaid} call-out fee(s), paid out {$payouts} goods-cash payout(s), compensated {$partial} partly-failed job(s).");

        return self::SUCCESS;
    }
}
