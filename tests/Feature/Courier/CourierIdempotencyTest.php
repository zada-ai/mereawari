<?php

namespace Tests\Feature\Courier;

use App\Models\Payment\DriverWalletHistory;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierStopProof;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;

/**
 * A driver on a patchy connection repeats requests whose replies were lost, and an offline queue
 * replays them. Every stop action must therefore be safe to send twice.
 */
class CourierIdempotencyTest extends CourierTestCase
{
    private CourierStopService $stops;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->stops = app(CourierStopService::class);
    }

    private function claimed($driver, array $payload = []): CourierOrder
    {
        return app(CourierPoolService::class)->claim($driver, $this->createJob($payload)->id);
    }

    private function proof(): array
    {
        return [['type' => 'photo', 'file_path' => 'p.jpg']];
    }

    public function test_arriving_twice_is_harmless_and_keeps_the_first_arrival_time(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed($driver);
        $pickup = $order->stops[0];

        $first = $this->stops->arrive($driver, $pickup->id);
        $arrivedAt = $first->arrived_at;
        $this->travel(5)->minutes();
        $second = $this->stops->arrive($driver, $pickup->id);

        $this->assertSame('arrived', $second->status);
        $this->assertEquals($arrivedAt, $second->arrived_at, 'the replay must not rewrite history');
        $this->assertSame('in_progress', $order->fresh()->status);
    }

    public function test_completing_twice_stores_one_proof_and_one_set_of_parcel_changes(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed($driver);
        [$pickup, $drop] = $order->stops;
        $this->stops->arrive($driver, $pickup->id);
        $this->stops->complete($driver, $pickup->id);
        $this->stops->arrive($driver, $drop->id);

        $this->stops->complete($driver, $drop->id, $this->proof());
        $again = $this->stops->complete($driver, $drop->id, $this->proof());

        $this->assertSame('completed', $again->status);
        $this->assertSame(1, CourierStopProof::where('courier_stop_id', $drop->id)->count(), 'no duplicate proof');
        $this->assertSame('delivered', $order->parcels()->first()->status);
    }

    public function test_replaying_the_final_drop_off_after_the_job_finished_still_succeeds_and_pays_once(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $order = $this->claimed($driver, ['user_id' => $customer->id, 'payment_method' => 'wallet']);
        [$pickup, $drop] = $order->stops;
        $this->stops->arrive($driver, $pickup->id);
        $this->stops->complete($driver, $pickup->id);
        $this->stops->arrive($driver, $drop->id);
        $this->stops->complete($driver, $drop->id, $this->proof());
        $this->assertSame('completed', CourierOrder::find($order->id)->status);

        // The reply to that last request is lost; the app tries again.
        $replay = $this->stops->complete($driver, $drop->id, $this->proof());

        $this->assertSame('completed', $replay->status);
        $this->assertSame(1, CourierStopProof::count());
        $this->assertSame(1, DriverWalletHistory::where('remarks', 'courier_delivery_earning')->count(), 'paid exactly once');
        $this->assertNotNull(CourierOrder::find($order->id)->settled_at);
    }

    public function test_failing_twice_does_not_fail_things_a_second_time(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed($driver);
        $pickup = $order->stops[0];

        $this->stops->fail($driver, $pickup->id, 'sender_unavailable');
        $failedAt = $order->stops()->find($pickup->id)->completed_at;
        $this->travel(5)->minutes();
        $again = $this->stops->fail($driver, $pickup->id, 'sender_unavailable');

        $this->assertSame('failed', $again->status);
        $this->assertEquals($failedAt, $again->completed_at);
        $this->assertSame('failed', CourierOrder::find($order->id)->status);
    }

    public function test_real_mistakes_are_still_refused(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed($driver);
        [$pickup, $drop] = $order->stops;

        // Skipping ahead is not a replay.
        try {
            $this->stops->complete($driver, $pickup->id);
            $this->fail('Completing without arriving must still be refused');
        } catch (CourierException $e) {
            $this->assertSame('not_arrived', $e->errorCode);
        }

        // A completed stop cannot be failed afterwards.
        $this->stops->arrive($driver, $pickup->id);
        $this->stops->complete($driver, $pickup->id);
        try {
            $this->stops->fail($driver, $pickup->id, 'changed_mind');
            $this->fail('A completed stop must not be failable');
        } catch (CourierException $e) {
            $this->assertSame('invalid_stop_state', $e->errorCode);
        }
    }

    public function test_new_work_on_a_finished_job_is_refused_only_replays_get_through(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed($driver);
        [$pickup, $drop] = $order->stops;
        app(CourierOrderService::class)->cancel($order); // dispatcher cancels before anything is done

        foreach ([
            fn () => $this->stops->arrive($driver, $pickup->id),
            fn () => $this->stops->complete($driver, $pickup->id),
        ] as $action) {
            try {
                $action();
                $this->fail('A cancelled job must not accept new work');
            } catch (CourierException $e) {
                $this->assertSame('job_not_active', $e->errorCode);
            }
        }
        $this->assertSame('cancelled', CourierOrder::find($order->id)->status);
    }

    public function test_a_replay_cannot_be_used_to_touch_someone_elses_job(): void
    {
        $driver = $this->makeDriver();
        $stranger = $this->makeDriver();
        $order = $this->claimed($driver);
        [$pickup] = $order->stops;
        $this->stops->arrive($driver, $pickup->id);
        $this->stops->complete($driver, $pickup->id);

        try {
            $this->stops->complete($stranger, $pickup->id);
            $this->fail('Another driver must not be able to replay it');
        } catch (CourierException $e) {
            $this->assertSame('not_your_job', $e->errorCode);
        }
    }
}
