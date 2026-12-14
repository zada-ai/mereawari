<?php

namespace Tests\Feature\Courier;

use App\Models\Payment\DriverWallet;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;

/** Shared set-up for the return-job tests: jobs that fail at the door, and what came of them. */
trait MakesReturnJobs
{
    /** One pickup, two drop-offs, one parcel for each. */
    private function twoDrops(array $extra = []): CourierOrder
    {
        $payload = $this->jobPayload($extra['payload'] ?? []);
        $payload['stops'] = [
            ['type' => 'pickup', 'address' => 'Sender St', 'latitude' => 12.9, 'longitude' => 77.6, 'contact_name' => 'Sam', 'contact_mobile' => '9000000001'],
            ['type' => 'dropoff', 'address' => 'Drop A', 'latitude' => 12.95, 'longitude' => 77.6, 'contact_name' => 'Ann', 'contact_mobile' => '9000000002'],
            ['type' => 'dropoff', 'address' => 'Drop B', 'latitude' => 12.97, 'longitude' => 77.6, 'contact_name' => 'Bob', 'contact_mobile' => '9000000003'],
        ];
        $payload['parcels'] = [
            ['pickup_index' => 0, 'dropoff_index' => 1, 'description' => 'Vase', 'weight_kg' => 1],
            ['pickup_index' => 0, 'dropoff_index' => 2, 'description' => 'Book', 'weight_kg' => 1],
        ];

        return app(CourierOrderService::class)->create($payload + ($extra['order'] ?? []));
    }

    private function oneDrop(array $order = []): CourierOrder
    {
        return app(CourierOrderService::class)->create($this->jobPayload() + $order);
    }

    /** The driver collects every parcel, then deals with each drop-off: a string = fail it for that reason, null = deliver it. */
    private function attempt(CourierOrder $order, $driver, array $outcomes = ['recipient_unavailable']): CourierOrder
    {
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        $stops = app(CourierStopService::class);
        foreach ($claimed->stops->where('type', 'pickup') as $p) {
            $this->arriveAt($driver, $p);
            $stops->complete($driver, $p->id);
        }
        foreach ($claimed->stops->where('type', 'dropoff')->values() as $i => $d) {
            $this->arriveAt($driver, $d);
            $outcome = $outcomes[$i] ?? null;
            if ($outcome) {
                $stops->fail($driver, $d->id, $outcome);
            } else {
                $stops->complete($driver, $d->id, [['type' => 'photo', 'file_path' => 'p.jpg'], ['type' => 'otp', 'value' => $d->otp]]);
            }
        }

        return CourierOrder::find($order->id);
    }

    private function returnJob(CourierOrder $parent): ?CourierOrder
    {
        return CourierOrder::query()->where('return_of_order_id', $parent->id)->first();
    }

    private function driverWallet($driver): float
    {
        return (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance');
    }
}
