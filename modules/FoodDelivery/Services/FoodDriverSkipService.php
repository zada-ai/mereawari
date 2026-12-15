<?php

namespace Modules\FoodDelivery\Services;

use App\Models\Request\DriverRejectedRequest;
use App\Models\Request\Request;
use Illuminate\Support\Facades\Log;
use Modules\FoodDelivery\Models\FoodOrder;

/**
 * Order-level driver skip list for food dispatch waves.
 *
 * Prefer other drivers in-radius after reject/timeout; if nobody else remains,
 * clear the skip list so the same driver can be offered again.
 */
class FoodDriverSkipService
{
    public function orderForRequest(Request $request): ?FoodOrder
    {
        if ($request->transport_type !== 'food' || ! $request->food_order_id) {
            return null;
        }

        return FoodOrder::query()->find($request->food_order_id);
    }

    public function skippedIds(FoodOrder $order): array
    {
        return array_values(array_unique(array_map(
            'intval',
            $order->skipped_driver_ids ?? []
        )));
    }

    public function append(FoodOrder $order, int $driverId): void
    {
        if ($driverId <= 0) {
            return;
        }

        $ids = $this->skippedIds($order);
        if (in_array($driverId, $ids, true)) {
            return;
        }

        $ids[] = $driverId;
        $order->update(['skipped_driver_ids' => $ids]);

        Log::info('Food driver skip appended', [
            'order_id' => $order->id,
            'driver_id' => $driverId,
            'skipped_driver_ids' => $ids,
        ]);
    }

    public function appendFromRequest(Request $request, int $driverId): void
    {
        $order = $this->orderForRequest($request);
        if (! $order) {
            return;
        }

        $this->append($order, $driverId);
    }

    public function clear(FoodOrder $order): void
    {
        if ($this->skippedIds($order) === []) {
            return;
        }

        $order->update(['skipped_driver_ids' => []]);
    }

    /**
     * When every in-radius candidate was skipped, clear skips (and same-trip
     * reject rows for those drivers) so the same driver can be re-offered.
     *
     * @param  list<int|string>  $driverIds
     */
    public function clearAndAllowDriversAgain(FoodOrder $order, Request $request, array $driverIds): void
    {
        $ids = array_values(array_unique(array_map('intval', $driverIds)));
        $this->clear($order);

        if ($ids !== []) {
            DriverRejectedRequest::query()
                ->where('request_id', $request->id)
                ->whereIn('driver_id', $ids)
                ->delete();
        }

        Log::info('Food driver skips cleared; allowing same drivers again', [
            'order_id' => $order->id,
            'request_id' => $request->id,
            'reincluded_driver_ids' => $ids,
        ]);
    }
}
