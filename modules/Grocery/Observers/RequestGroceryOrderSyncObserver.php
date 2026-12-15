<?php

namespace Modules\Grocery\Observers;

use App\Models\Request\Request;
use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Grocery\Models\GroceryOrder;
use Modules\Grocery\Services\GroceryCancellationService;
use Modules\Grocery\Services\StoreEarningsService;

class RequestGroceryOrderSyncObserver
{
    public function updated(Request $request): void
    {
        if ($request->transport_type !== 'grocery' || ! $request->grocery_order_id) {
            return;
        }

        $order = GroceryOrder::query()->find($request->grocery_order_id);
        if (! $order || $order->status->isTerminal()) {
            return;
        }

        if ($request->is_cancelled) {
            app(GroceryCancellationService::class)->executeCancelFromTrip($order, $request);

            return;
        }

        if ($request->is_completed && ! in_array($order->status, [GroceryOrderStatus::Delivered, GroceryOrderStatus::Rated], true)) {
            $order->update(['status' => GroceryOrderStatus::Delivered]);
            $order->load(['store', 'user', 'items.product', 'trip']);
            app(StoreEarningsService::class)->finalizeSettlement(
                $order,
                $request->driver_id ? (int) $request->driver_id : null
            );

            return;
        }

        if ($request->is_trip_start && $order->status !== GroceryOrderStatus::PickedUp) {
            $order->update(['status' => GroceryOrderStatus::PickedUp]);

            return;
        }

        if ($request->driver_id && $request->accepted_at && $order->status !== GroceryOrderStatus::DriverAssigned) {
            if (in_array($order->status, [GroceryOrderStatus::StoreAccepted, GroceryOrderStatus::Picking, GroceryOrderStatus::Packed, GroceryOrderStatus::ReadyForPickup], true)) {
                $order->update(['status' => GroceryOrderStatus::DriverAssigned]);
            }
        }
    }
}
