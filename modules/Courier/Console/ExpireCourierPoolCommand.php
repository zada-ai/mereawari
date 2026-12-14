<?php

namespace Modules\Courier\Console;

use Illuminate\Console\Command;
use Modules\Courier\Services\CourierPoolService;

/**
 * @group Courier-Command-Expire-Pool
 *
 * Expires unclaimed pool jobs and publishes scheduled jobs that are now due.
 */
class ExpireCourierPoolCommand extends Command
{
    protected $signature = 'courier:expire-pool';

    protected $description = 'Expire stale courier pool jobs and publish due scheduled jobs';

    public function handle(CourierPoolService $pool): int
    {
        if ((int) get_settings(config('courier.setting_key', 'courier-delivery-addon')) !== 1) {
            return self::SUCCESS;
        }

        $published = $pool->publishDueScheduled();
        $widened = $pool->widenStale();
        $expired = $pool->expireStale();

        $this->info("Published {$published} scheduled job(s), widened {$widened}, expired {$expired} stale job(s).");

        return self::SUCCESS;
    }
}
