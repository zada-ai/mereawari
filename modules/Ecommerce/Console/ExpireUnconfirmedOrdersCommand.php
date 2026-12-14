<?php

namespace Modules\Ecommerce\Console;

use Illuminate\Console\Command;
use Modules\Ecommerce\Services\EcommerceOrderService;

/**
 * @group Ecommerce-Command-Expire-Unconfirmed
 *
 * Expires sub-orders a seller did not confirm in time (stock released, paid money refunded) and releases online
 * orders whose payment window ran out (stock released; nothing was paid).
 */
class ExpireUnconfirmedOrdersCommand extends Command
{
    protected $signature = 'ecommerce:expire-unconfirmed';

    protected $description = 'Expire unconfirmed ecommerce sub-orders and release unpaid online orders';

    public function handle(EcommerceOrderService $orders): int
    {
        if ((int) get_settings(config('ecommerce.setting_key', 'ecommerce-addon')) !== 1) {
            return self::SUCCESS;
        }

        $unconfirmed = $orders->expireOverdue();
        $unpaid = $orders->expireUnpaid();

        $this->info("Expired {$unconfirmed} unconfirmed sub-order(s) and released {$unpaid} unpaid sub-order(s).");

        return self::SUCCESS;
    }
}
