<?php

namespace Tests\Feature\Courier;

use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Support\CourierJobPresenter;

/**
 * Regenerates the JSON fixtures the driver app's contract test parses
 * (remart-driver/test/features/jobs/fixtures). Skipped unless COURIER_DUMP_FIXTURES is set.
 */
class DumpDriverContractFixturesTest extends CourierTestCase
{
    public function test_dump_fixtures(): void
    {
        $dir = env('COURIER_DUMP_FIXTURES');
        if (! $dir) {
            $this->markTestSkipped('Set COURIER_DUMP_FIXTURES=<dir> to regenerate driver-app fixtures.');
        }

        $this->seedPricing();
        $electronics = \Modules\Courier\Models\CourierParcelCategory::query()->create(['code' => 'electronics', 'surcharge' => 10, 'sort_order' => 1, 'active' => true]);
        $electronics->translations()->create(['locale' => 'en', 'name' => 'Electronics']);
        $payload = $this->jobPayload();
        $payload['pod_requirements'] = ['photo' => true, 'otp' => true, 'signature' => false];
        $payload['stops'][1]['cod_amount'] = 250;
        $payload['stops'][] = ['type' => 'dropoff', 'address' => 'C', 'latitude' => 12.97, 'longitude' => 77.6];
        $payload['parcels'][] = ['pickup_index' => 0, 'dropoff_index' => 2, 'weight_kg' => 8, 'is_fragile' => true, 'description' => 'Vase', 'category_id' => $electronics->id];
        $order = app(\Modules\Courier\Services\CourierOrderService::class)->create($payload);

        $driver = $this->makeDriver();
        $pool = app(CourierPoolService::class);
        $list = $pool->poolFor($driver, 12.9, 77.6);
        file_put_contents("$dir/pool.json", json_encode(['success' => true, 'data' => $list->map(fn ($o) => CourierJobPresenter::card($o))->all()], JSON_PRETTY_PRINT));

        $claimed = $pool->claim($driver, $order->id);
        file_put_contents("$dir/job_assigned.json", json_encode(['success' => true, 'data' => CourierJobPresenter::detail($claimed)], JSON_PRETTY_PRINT));

        $stops = app(CourierStopService::class);
        $stops->arrive($driver, $claimed->stops[0]->id);
        $stops->complete($driver, $claimed->stops[0]->id);
        $stops->arrive($driver, $claimed->stops[1]->id);
        $order = $claimed->fresh(['stops.proofs', 'parcels']);
        file_put_contents("$dir/job_in_progress.json", json_encode(['success' => true, 'data' => CourierJobPresenter::detail($order)], JSON_PRETTY_PRINT));

        // A parcel refused at the door comes back as a return job for the same driver.
        $this->setting('courier_return_enabled', '1');
        $this->setting('courier_return_fee_percent', '50');
        $failing = app(\Modules\Courier\Services\CourierOrderService::class)->create($this->jobPayload() + ['payment_method' => 'cash']);
        $claimedFailing = $pool->claim($driver, $failing->id);
        $pickup = $claimedFailing->stops->firstWhere('type', 'pickup');
        $drop = $claimedFailing->stops->firstWhere('type', 'dropoff');
        $stops->arrive($driver, $pickup->id);
        $stops->complete($driver, $pickup->id);
        $stops->arrive($driver, $drop->id);
        $stops->fail($driver, $drop->id, 'recipient_refused');
        $return = CourierOrder::query()->where('return_of_order_id', $failing->id)->firstOrFail();
        file_put_contents("$dir/job_return.json", json_encode(['success' => true, 'data' => CourierJobPresenter::detail($return->fresh(['stops.proofs', 'parcels']))], JSON_PRETTY_PRINT));

        // The reasons the app offers when a stop cannot be completed: the built-in ones plus one an admin added.
        $this->addDriverReason('gate_locked', 'dropoff', true);
        \Modules\Courier\Models\CourierCancellationReason::query()->where('code', 'gate_locked')->first()
            ->translations()->create(['locale' => 'en', 'label' => 'Gate is locked']);
        file_put_contents("$dir/failure_reasons.json", json_encode(['success' => true, 'data' => ['reasons' => app(\Modules\Courier\Services\CourierCancellationReasonService::class)->driverPayloads()]], JSON_PRETTY_PRINT));

        $this->assertFileExists("$dir/job_in_progress.json");
    }
}
