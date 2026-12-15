<?php

namespace Tests\Feature\Courier;

use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierStopProof;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;

class CourierStopFlowTest extends CourierTestCase
{
    private CourierStopService $stops;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->stops = app(CourierStopService::class);
    }

    private function claimed(array $payload = [], $driver = null): array
    {
        $driver ??= $this->makeDriver();
        $order = $this->createJob($payload);
        $order = app(CourierPoolService::class)->claim($driver, $order->id);

        return [$order, $driver];
    }

    private function assertDomainError(string $code, callable $fn): void
    {
        try {
            $fn();
            $this->fail("Expected CourierException {$code}");
        } catch (CourierException $e) {
            $this->assertSame($code, $e->errorCode);
        }
    }

    public function test_happy_path_completes_job_and_marks_parcels(): void
    {
        [$order, $driver] = $this->claimed();
        [$pickup, $drop] = $order->stops;

        $this->stops->arrive($driver, $pickup->id);
        $this->assertSame('in_progress', CourierOrder::find($order->id)->status);
        $this->stops->complete($driver, $pickup->id);
        $this->assertSame('picked_up', $order->parcels()->first()->status);

        $this->stops->arrive($driver, $drop->id);
        $this->stops->complete($driver, $drop->id, [['type' => 'photo', 'file_path' => 'courier/proofs/x.jpg']]);

        $fresh = CourierOrder::find($order->id);
        $this->assertSame('completed', $fresh->status);
        $this->assertSame('delivered', $order->parcels()->first()->status);
        $this->assertSame(1, CourierStopProof::count());
    }

    public function test_dropoff_is_blocked_until_its_parcels_are_picked_up(): void
    {
        [$order, $driver] = $this->claimed();

        $this->assertDomainError('pickup_pending', fn () => $this->stops->arrive($driver, $order->stops[1]->id));
    }

    public function test_complete_requires_arrival_first(): void
    {
        [$order, $driver] = $this->claimed();

        $this->assertDomainError('not_arrived', fn () => $this->stops->complete($driver, $order->stops[0]->id));
    }

    public function test_required_proofs_are_enforced_on_dropoff(): void
    {
        [$order, $driver] = $this->claimed(['pod_requirements' => ['photo' => true, 'otp' => true, 'signature' => true]]);
        [$pickup, $drop] = $order->stops;
        $this->stops->arrive($driver, $pickup->id);
        $this->stops->complete($driver, $pickup->id); // pickups need no proof
        $this->stops->arrive($driver, $drop->id);

        $this->assertDomainError('proof_photo_required', fn () => $this->stops->complete($driver, $drop->id, []));
        $photo = ['type' => 'photo', 'file_path' => 'p.jpg'];
        $this->assertDomainError('proof_signature_required', fn () => $this->stops->complete($driver, $drop->id, [$photo]));
        $sig = ['type' => 'signature', 'file_path' => 's.png'];
        $this->assertDomainError('invalid_otp', fn () => $this->stops->complete($driver, $drop->id, [$photo, $sig, ['type' => 'otp', 'value' => '0000x']]));

        $this->stops->complete($driver, $drop->id, [$photo, $sig, ['type' => 'otp', 'value' => $drop->otp]]);
        $this->assertSame('completed', CourierOrder::find($order->id)->status);
        $this->assertTrue((bool) CourierStopProof::where('type', 'otp')->first()->verified);
    }

    public function test_per_stop_requirements_override_the_job_default(): void
    {
        $payload = $this->jobPayload(['pod_requirements' => ['photo' => true, 'otp' => false, 'signature' => false]]);
        $payload['stops'][1]['pod_requirements'] = ['photo' => false, 'otp' => true, 'signature' => false];
        $order = app(\Modules\Courier\Services\CourierOrderService::class)->create($payload);
        $driver = $this->makeDriver();
        $order = app(CourierPoolService::class)->claim($driver, $order->id);
        [$pickup, $drop] = $order->stops;
        $this->stops->arrive($driver, $pickup->id);
        $this->stops->complete($driver, $pickup->id);
        $this->stops->arrive($driver, $drop->id);

        $this->stops->complete($driver, $drop->id, [['type' => 'otp', 'value' => $drop->otp]]); // no photo needed
        $this->assertSame('completed', CourierOrder::find($order->id)->status);
    }

    public function test_failed_pickup_fails_dependent_dropoff_and_the_job(): void
    {
        [$order, $driver] = $this->claimed();
        [$pickup, $drop] = $order->stops;

        $this->stops->fail($driver, $pickup->id, 'sender_unavailable');

        $this->assertSame('failed', $drop->fresh()->status);
        $this->assertSame('pickup_failed', $drop->fresh()->failure_reason_code);
        $this->assertSame('failed', CourierOrder::find($order->id)->status);
        $this->assertSame('failed', $order->parcels()->first()->status);
    }

    public function test_multi_stop_job_with_one_failed_dropoff_still_completes(): void
    {
        $payload = $this->jobPayload();
        $payload['stops'] = [
            ['type' => 'pickup', 'address' => 'P', 'latitude' => 12.90, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D1', 'latitude' => 12.92, 'longitude' => 77.60, 'cod_amount' => 500],
            ['type' => 'dropoff', 'address' => 'D2', 'latitude' => 12.94, 'longitude' => 77.60],
        ];
        $payload['parcels'] = [
            ['pickup_index' => 0, 'dropoff_index' => 1, 'weight_kg' => 1],
            ['pickup_index' => 0, 'dropoff_index' => 2, 'weight_kg' => 1],
        ];
        $driver = $this->makeDriver();
        $order = app(CourierPoolService::class)->claim($driver, app(\Modules\Courier\Services\CourierOrderService::class)->create($payload)->id);
        [$p, $d1, $d2] = $order->stops;

        $this->assertGreaterThan(0, (float) $order->extra_stop_fare); // 3 stops = 1 extra
        $this->assertEquals(500, $order->cod_amount);

        $this->stops->arrive($driver, $p->id);
        $this->stops->complete($driver, $p->id);
        $this->stops->arrive($driver, $d1->id);
        $this->stops->complete($driver, $d1->id, [['type' => 'photo', 'file_path' => 'a.jpg']]);
        $this->assertSame('in_progress', CourierOrder::find($order->id)->status);

        $this->stops->fail($driver, $d2->id, 'recipient_unavailable');

        $fresh = CourierOrder::find($order->id);
        $this->assertSame('completed', $fresh->status);
        $this->assertTrue((bool) $fresh->cod_collected); // the only COD stop (D1) was completed; D2 has none
    }

    public function test_cod_collected_when_every_cod_stop_completed(): void
    {
        $payload = $this->jobPayload();
        $payload['stops'][1]['cod_amount'] = 250;
        $driver = $this->makeDriver();
        $order = app(CourierPoolService::class)->claim($driver, app(\Modules\Courier\Services\CourierOrderService::class)->create($payload)->id);
        [$p, $d] = $order->stops;
        $this->stops->arrive($driver, $p->id);
        $this->stops->complete($driver, $p->id);
        $this->stops->arrive($driver, $d->id);
        $this->stops->complete($driver, $d->id, [['type' => 'photo', 'file_path' => 'a.jpg']]);

        $this->assertTrue((bool) CourierOrder::find($order->id)->cod_collected);
    }

    public function test_another_driver_cannot_touch_the_job(): void
    {
        [$order] = $this->claimed();

        $this->assertDomainError('not_your_job', fn () => $this->stops->arrive($this->makeDriver(), $order->stops[0]->id));
    }

    public function test_driver_sequence_validation(): void
    {
        $payload = $this->jobPayload();
        $payload['stops'] = [
            ['type' => 'pickup', 'address' => 'P1', 'latitude' => 12.90, 'longitude' => 77.60],
            ['type' => 'pickup', 'address' => 'P2', 'latitude' => 12.91, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D1', 'latitude' => 12.95, 'longitude' => 77.60],
        ];
        $payload['parcels'] = [
            ['pickup_index' => 0, 'dropoff_index' => 2],
            ['pickup_index' => 1, 'dropoff_index' => 2],
        ];
        $driver = $this->makeDriver();
        $order = app(CourierPoolService::class)->claim($driver, app(\Modules\Courier\Services\CourierOrderService::class)->create($payload)->id);
        [$p1, $p2, $d1] = $order->stops;

        // Driver may swap the two pickups.
        $updated = $this->stops->setDriverSequence($driver, $order->id, [$p2->id, $p1->id, $d1->id]);
        $this->assertSame([2, 1, 3], $updated->stops->pluck('driver_sequence')->all());

        $this->assertDomainError('pickup_after_dropoff', fn () => $this->stops->setDriverSequence($driver, $order->id, [$p1->id, $d1->id, $p2->id]));
        $this->assertDomainError('invalid_sequence', fn () => $this->stops->setDriverSequence($driver, $order->id, [$p1->id, $d1->id]));
        $this->assertDomainError('invalid_sequence', fn () => $this->stops->setDriverSequence($driver, $order->id, [$p1->id, $p1->id, $d1->id]));
    }

    public function test_next_stop_suggestion_is_nearest_workable_stop(): void
    {
        $payload = $this->jobPayload();
        $payload['stops'] = [
            ['type' => 'pickup', 'address' => 'P1', 'latitude' => 12.90, 'longitude' => 77.60],
            ['type' => 'pickup', 'address' => 'P2', 'latitude' => 12.99, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D1', 'latitude' => 12.901, 'longitude' => 77.60], // closest, but locked
        ];
        $payload['parcels'] = [['pickup_index' => 0, 'dropoff_index' => 2], ['pickup_index' => 1, 'dropoff_index' => 2]];
        $driver = $this->makeDriver();
        $order = app(CourierPoolService::class)->claim($driver, app(\Modules\Courier\Services\CourierOrderService::class)->create($payload)->id);
        [$p1, $p2, $d1] = $order->stops;

        // Standing next to D1: it is closest but locked, so the nearest pickup (P1) wins.
        $this->assertSame($p1->id, $this->stops->suggestNextStop($order, 12.901, 77.60)->id);

        $this->stops->arrive($driver, $p1->id);
        $this->stops->complete($driver, $p1->id);
        // D1 still locked (P2's parcel not collected) -> P2.
        $this->assertSame($p2->id, $this->stops->suggestNextStop($order->fresh(), 12.901, 77.60)->id);
    }
}
