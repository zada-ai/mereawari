<?php

namespace Modules\Pharmacy\Services;

use Modules\Pharmacy\Models\PharmacyOrder;

/**
 * @group Pharmacy-Service-Order-Driver-Dispatch
 *
 * Triggers driver trip dispatch when a store accepts or marks an order ready.
 */
class PharmacyOrderDriverDispatchService
{
    public function __construct(private readonly PharmacyTripService $trips)
    {
    }

    public function onStoreAccepted(PharmacyOrder $order): void
    {
        $this->trips->maybeDispatch($order, 'accepted');
    }

    public function onReadyForPickup(PharmacyOrder $order): void
    {
        $this->trips->maybeDispatch($order, 'ready');
    }
}
