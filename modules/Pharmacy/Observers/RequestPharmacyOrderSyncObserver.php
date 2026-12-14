<?php

namespace Modules\Pharmacy\Observers;

use App\Models\Request\Request;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Services\PharmacyCancellationService;
use Modules\Pharmacy\Services\StoreEarningsService;

class RequestPharmacyOrderSyncObserver
{
    public function updated(Request $request): void
    {
        if ($request->transport_type !== 'pharmacy' || ! $request->pharmacy_order_id) {
            return;
        }

        $order = PharmacyOrder::query()->find($request->pharmacy_order_id);
        if (! $order || $order->status->isTerminal()) {
            return;
        }

        if ($request->is_cancelled) {
            app(PharmacyCancellationService::class)->executeCancelFromTrip($order, $request);

            return;
        }

        if ($request->is_completed && ! in_array($order->status, [PharmacyOrderStatus::Delivered, PharmacyOrderStatus::Rated], true)) {
            $order->update(['status' => PharmacyOrderStatus::Delivered]);
            $order->load(['store', 'user', 'items.product', 'trip']);
            app(StoreEarningsService::class)->finalizeSettlement(
                $order,
                $request->driver_id ? (int) $request->driver_id : null
            );

            return;
        }

        if ($request->is_trip_start && $order->status !== PharmacyOrderStatus::PickedUp) {
            $order->update(['status' => PharmacyOrderStatus::PickedUp]);

            return;
        }

        if ($request->driver_id && $request->accepted_at && $order->status !== PharmacyOrderStatus::DriverAssigned) {
            if (in_array($order->status, [PharmacyOrderStatus::StoreAccepted, PharmacyOrderStatus::Dispensing, PharmacyOrderStatus::ReadyForPickup], true)) {
                $order->update(['status' => PharmacyOrderStatus::DriverAssigned]);
            }
        }
    }
}
