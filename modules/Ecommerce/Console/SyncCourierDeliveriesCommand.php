<?php

namespace Modules\Ecommerce\Console;

use Illuminate\Console\Command;
use Modules\Ecommerce\Services\EcommerceCourierService;

/**
 * @group Ecommerce-Command-Sync-Courier
 *
 * Repair sweep for delivery by Courier: hands over packed shares whose courier job was never created and mirrors
 * the job's state onto any share whose event was missed.
 */
class SyncCourierDeliveriesCommand extends Command
{
    protected $signature = 'ecommerce:sync-courier';

    protected $description = 'Hand over packed marketplace orders to Courier and mirror courier job progress';

    public function handle(EcommerceCourierService $courier, \Modules\Ecommerce\Services\EcommerceReturnCourierService $returns): int
    {
        if ((int) get_settings(config('ecommerce.setting_key', 'ecommerce-addon')) !== 1) {
            return self::SUCCESS;
        }

        $result = $courier->sweep();
        $this->info("Handed over {$result['handed_off']} order(s), checked {$result['synced']} in delivery.");

        $back = $returns->sweep();
        $this->info("Return pickups: started {$back['handed_off']}, checked {$back['synced']}.");

        return self::SUCCESS;
    }
}
