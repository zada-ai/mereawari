<?php

namespace Modules\Ecommerce\Console;

use Illuminate\Console\Command;
use Modules\Ecommerce\Services\EcommercePayoutService;

/**
 * @group Ecommerce-Command-Build-Payouts
 *
 * Builds the weekly seller payout batches. An admin then pays each batch outside the system and marks it paid.
 */
class BuildPayoutsCommand extends Command
{
    protected $signature = 'ecommerce:build-payouts';

    protected $description = 'Build marketplace seller payout batches from payable earnings';

    public function handle(EcommercePayoutService $payouts): int
    {
        if ((int) get_settings(config('ecommerce.setting_key', 'ecommerce-addon')) !== 1) {
            return self::SUCCESS;
        }

        $this->info('Built '.$payouts->buildAll().' payout batch(es).');

        return self::SUCCESS;
    }
}
