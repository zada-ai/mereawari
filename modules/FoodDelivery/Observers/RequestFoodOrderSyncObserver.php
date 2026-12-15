<?php

namespace Modules\FoodDelivery\Observers;

use App\Models\Request\Request;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Services\FoodCancellationService;
use Modules\FoodDelivery\Services\FoodCustomerNotificationService;
use Modules\FoodDelivery\Services\FoodStoreNotificationService;
use Modules\FoodDelivery\Services\StoreEarningsService;

class RequestFoodOrderSyncObserver
{
    public function updated(Request $request): void
    {
        if ($request->transport_type !== 'food' || ! $request->food_order_id) {
            return;
        }

        $order = FoodOrder::query()->find($request->food_order_id);
        if (! $order || $order->status->isTerminal()) {
            return;
        }

        if ($request->is_cancelled) {
            app(FoodCancellationService::class)->executeCancelFromTrip($order, $request);

            return;
        }

        if ($request->is_completed && ! in_array($order->status, [FoodOrderStatus::Delivered, FoodOrderStatus::Rated], true)) {
            $order->update(['status' => FoodOrderStatus::Delivered]);
            $order->load(['store', 'user', 'items.menuItem', 'trip']);
            app(StoreEarningsService::class)->finalizeSettlement(
                $order,
                $request->driver_id ? (int) $request->driver_id : null
            );
            $this->notifyCustomer($order->fresh());

            return;
        }

        if ($request->is_trip_start && $order->status !== FoodOrderStatus::PickedUp) {
            $order->update(['status' => FoodOrderStatus::PickedUp]);
            $this->notifyCustomer($order->fresh());

            return;
        }

        if ($request->wasChanged('is_driver_arrived') && (bool) $request->is_driver_arrived) {
            $order->loadMissing(['user', 'store']);
            app(FoodCustomerNotificationService::class)->notifyDriverArrived($order);

            return;
        }

        if ($request->driver_id && $request->accepted_at && $order->status !== FoodOrderStatus::DriverAssigned) {
            if (in_array($order->status, [FoodOrderStatus::StoreAccepted, FoodOrderStatus::Preparing, FoodOrderStatus::ReadyForPickup], true)) {
                $order->update(['status' => FoodOrderStatus::DriverAssigned]);
                $this->notifyCustomer($order->fresh());
            }
        }
    }

    private function notifyCustomer(FoodOrder $order): void
    {
        $order->loadMissing(['user', 'store']);
        app(FoodCustomerNotificationService::class)->notifyStatusChange($order);
        app(FoodStoreNotificationService::class)->notifyStatusChange($order);
    }
}
