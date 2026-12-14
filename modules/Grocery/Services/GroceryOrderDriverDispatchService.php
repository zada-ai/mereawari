<?php

namespace Modules\Grocery\Services;

use Modules\Grocery\Models\GroceryOrder;

/**
 * @group Grocery-Service-Order-Driver-Dispatch
 *
 * Triggers driver trip dispatch when a store accepts or marks an order ready.
 */
class GroceryOrderDriverDispatchService
{
    public function __construct(private readonly GroceryTripService $trips)
    {
    }

    public function onStoreAccepted(GroceryOrder $order): void
    {
        $this->trips->maybeDispatch($order, 'accepted');
    }

    public function onReadyForPickup(GroceryOrder $order): void
    {
        $this->trips->maybeDispatch($order, 'ready');
    }
}
