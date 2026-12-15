<?php

namespace Modules\FoodDelivery\Services;

use Modules\FoodDelivery\Models\FoodOrder;

/**
 * @group Food-Service-Order-Driver-Dispatch
 *
 * Triggers driver trip dispatch when a store accepts or marks an order ready.
 */
class FoodOrderDriverDispatchService
{
    /**
     * FoodOrderDriverDispatchService constructor.
     *
     * @param  FoodTripService  $trips
     */
    public function __construct(private readonly FoodTripService $trips)
    {
    }

    /**
     * Dispatch a driver trip when the store accepts the order (if assign-when is accept).
     */
    public function onStoreAccepted(FoodOrder $order): void
    {
        $this->trips->maybeDispatch($order, 'accepted');
    }

    /**
     * Dispatch a driver trip when the order is ready for pickup (if assign-when is ready).
     */
    public function onReadyForPickup(FoodOrder $order): void
    {
        $this->trips->maybeDispatch($order, 'ready');
    }
}
