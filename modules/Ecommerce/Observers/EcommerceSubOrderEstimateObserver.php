<?php

namespace Modules\Ecommerce\Observers;

use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Services\EcommerceShipmentEstimator;

/**
 * Keeps a package's delivery estimate in step with where it is: set when it is created, worked out again whenever its
 * status changes (whoever changes it: seller, courier sync, customer, admin, a sweep).
 */
class EcommerceSubOrderEstimateObserver
{
    public function creating(EcommerceSubOrder $sub): void
    {
        $this->refresh($sub);
    }

    public function updating(EcommerceSubOrder $sub): void
    {
        if ($sub->isDirty('status')) {
            $this->refresh($sub);
        }
    }

    private function refresh(EcommerceSubOrder $sub): void
    {
        try {
            app(EcommerceShipmentEstimator::class)->apply($sub);
        } catch (\Throwable $e) {
            // An estimate must never block an order from being placed or moved on.
            report($e);
        }
    }
}
