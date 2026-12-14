<?php

namespace Tests\Feature\Courier;

use App\Models\Payment\DriverWallet;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierStop;
use Modules\Courier\Services\CourierArrivalVerifier;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;

/**
 * "I've arrived" is checked against the phone's GPS. The pickup in these tests is at 12.9000, 77.6000;
 * 0.0009 degrees of latitude is about 100 m.
 */
class CourierArrivalCheckTest extends CourierTestCase
{
    private const LAT = 12.9000;
    private const LNG = 77.6000;
    private const PER_100M = 0.0009;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->setting('courier_arrival_radius_m', '150');
        $this->setting('courier_arrival_max_accuracy_m', '200');
        $this->setting('courier_arrival_enforcement', 'soft');
        $this->setting('courier_callout_fee_enabled', '1');
        $this->setting('courier_callout_fee_percent', '50');
    }

    private function pickupOf(CourierOrder $order): CourierStop
    {
        return $order->stops()->orderBy('sequence')->firstOrFail();
    }

    private function job(array $payload = []): array
    {
        $driver = $this->makeDriver();
        $order = app(CourierPoolService::class)->claim($driver, $this->createJob($payload + ['payment_method' => 'cash'])->id);

        return [$driver, $order, $this->pickupOf($order)];
    }

    /** @param  float  $metresNorth  how far from the stop the phone says it is */
    private function arriveFrom($driver, CourierStop $stop, float $metresNorth, ?float $accuracy = 5.0, bool $mocked = false): CourierStop
    {
        return app(CourierStopService::class)->arrive(
            $driver, $stop->id, self::LAT + ($metresNorth / 100) * self::PER_100M, self::LNG, $accuracy, $mocked
        );
    }

    private function verifier(): CourierArrivalVerifier
    {
        return app(CourierArrivalVerifier::class);
    }

    private function driverWallet($driver): float
    {
        return (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance');
    }

    // ---- the decision itself -----------------------------------------------------------------

    public function test_at_the_stop_and_close_to_it_is_verified(): void
    {
        [, , $stop] = $this->job();

        $here = $this->verifier()->verify($stop, self::LAT, self::LNG, 5);
        $this->assertTrue($here['verified']);
        $this->assertSame(0, $here['distance_m']);
        $this->assertNull($here['check']);

        $near = $this->verifier()->verify($stop, self::LAT + self::PER_100M, self::LNG, 5);
        $this->assertTrue($near['verified']);
        $this->assertEqualsWithDelta(100, $near['distance_m'], 3);
    }

    public function test_too_far_is_not_verified_and_says_how_far(): void
    {
        [, , $stop] = $this->job();

        $far = $this->verifier()->verify($stop, self::LAT + 4 * self::PER_100M, self::LNG, 5);

        $this->assertFalse($far['verified']);
        $this->assertSame('too_far', $far['check']);
        $this->assertEqualsWithDelta(400, $far['distance_m'], 5);
    }

    public function test_the_phones_own_error_widens_the_radius_a_little_but_only_so_far(): void
    {
        [, , $stop] = $this->job();
        $at190 = self::LAT + 1.9 * self::PER_100M;
        $at230 = self::LAT + 2.3 * self::PER_100M;

        $this->assertFalse($this->verifier()->verify($stop, $at190, self::LNG, 0)['verified'], '190 m is outside 150 m');
        $this->assertTrue($this->verifier()->verify($stop, $at190, self::LNG, 50)['verified'], 'a 50 m stated error allows 200 m');
        $this->assertFalse($this->verifier()->verify($stop, $at230, self::LNG, 120)['verified'], 'the allowance is capped at 50 m, so 200 m max');
    }

    public function test_no_location_a_fake_location_and_a_useless_signal_are_each_refused(): void
    {
        [, , $stop] = $this->job();

        $none = $this->verifier()->verify($stop, null, null);
        $this->assertSame(['verified' => false, 'distance_m' => null, 'check' => 'no_location'], $none);

        $mocked = $this->verifier()->verify($stop, self::LAT, self::LNG, 5, mocked: true);
        $this->assertFalse($mocked['verified'], 'standing right at the stop does not help if the location is fake');
        $this->assertSame('mocked', $mocked['check']);

        $weak = $this->verifier()->verify($stop, self::LAT, self::LNG, 300);
        $this->assertFalse($weak['verified']);
        $this->assertSame('inaccurate', $weak['check']);
    }

    public function test_the_radius_is_a_setting(): void
    {
        [, , $stop] = $this->job();
        $at100 = self::LAT + self::PER_100M;
        $this->assertTrue($this->verifier()->verify($stop, $at100, self::LNG, 0)['verified']);

        $this->setting('courier_arrival_radius_m', '50');

        $this->assertFalse($this->verifier()->verify($stop, $at100, self::LNG, 0)['verified']);
    }

    // ---- soft mode: never blocks, always records --------------------------------------------

    public function test_in_soft_mode_a_far_arrival_is_accepted_but_recorded_as_unverified(): void
    {
        [$driver, $order, $stop] = $this->job();

        $arrived = $this->arriveFrom($driver, $stop, 400);

        $this->assertSame('arrived', $arrived->status, 'a bad fix must never stop a real delivery');
        $this->assertSame('in_progress', CourierOrder::find($order->id)->status);
        $this->assertFalse((bool) $arrived->arrival_verified);
        $this->assertSame('too_far', $arrived->arrival_check);
        $this->assertEqualsWithDelta(400, $arrived->arrival_distance_m, 5);
        $this->assertNotNull($arrived->arrived_lat);
        $this->assertNotNull($arrived->arrived_at);
    }

    public function test_an_arrival_with_no_location_is_accepted_but_unverified(): void
    {
        [$driver, , $stop] = $this->job();

        $arrived = app(CourierStopService::class)->arrive($driver, $stop->id);

        $this->assertSame('arrived', $arrived->status);
        $this->assertFalse((bool) $arrived->arrival_verified);
        $this->assertSame('no_location', $arrived->arrival_check);
        $this->assertNull($arrived->arrival_distance_m);
    }

    public function test_the_work_carries_on_after_an_unverified_arrival(): void
    {
        [$driver, $order, $stop] = $this->job();
        $stops = app(CourierStopService::class);
        $this->arriveFrom($driver, $stop, 400);
        $stops->complete($driver, $stop->id);
        $drop = $order->stops()->where('type', 'dropoff')->first();
        $this->arriveFrom($driver, $drop, 0);
        $stops->complete($driver, $drop->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);

        $this->assertSame('completed', CourierOrder::find($order->id)->status);
    }

    public function test_tapping_again_from_closer_upgrades_an_unverified_arrival(): void
    {
        [$driver, , $stop] = $this->job();
        $first = $this->arriveFrom($driver, $stop, 400);
        $arrivedAt = $first->arrived_at;

        $second = $this->arriveFrom($driver, $stop, 20);

        $this->assertTrue((bool) $second->arrival_verified);
        $this->assertNull($second->arrival_check);
        $this->assertEqualsWithDelta(20, $second->arrival_distance_m, 3);
        $this->assertEquals($arrivedAt, $second->arrived_at, 'the arrival time is the first tap, not the upgrade');
    }

    public function test_a_verified_arrival_is_never_downgraded_by_a_later_bad_tap(): void
    {
        [$driver, , $stop] = $this->job();
        $this->arriveFrom($driver, $stop, 10);

        $again = $this->arriveFrom($driver, $stop, 900);

        $this->assertTrue((bool) $again->arrival_verified);
        $this->assertEqualsWithDelta(10, $again->arrival_distance_m, 3);
    }

    // ---- strict mode: refuse when not at the stop --------------------------------------------

    public function test_in_strict_mode_an_arrival_away_from_the_stop_is_refused_and_changes_nothing(): void
    {
        $this->setting('courier_arrival_enforcement', 'strict');
        [$driver, $order, $stop] = $this->job();

        try {
            $this->arriveFrom($driver, $stop, 400);
            $this->fail('Should be refused');
        } catch (CourierException $e) {
            $this->assertSame('too_far_from_stop', $e->errorCode);
            $this->assertStringContainsString('m from this stop', $e->getMessage());
            $this->assertSame(422, $e->httpStatus);
        }

        $this->assertSame('pending', $stop->fresh()->status);
        $this->assertSame('assigned', CourierOrder::find($order->id)->status);
    }

    /** @dataProvider strictRefusals */
    public function test_strict_mode_explains_each_kind_of_refusal(?float $metres, ?float $accuracy, bool $mocked, bool $noLocation, string $code): void
    {
        $this->setting('courier_arrival_enforcement', 'strict');
        [$driver, , $stop] = $this->job();

        try {
            $noLocation
                ? app(CourierStopService::class)->arrive($driver, $stop->id)
                : $this->arriveFrom($driver, $stop, $metres, $accuracy, $mocked);
            $this->fail('Should be refused');
        } catch (CourierException $e) {
            $this->assertSame($code, $e->errorCode);
        }
    }

    public static function strictRefusals(): array
    {
        return [
            'no location' => [null, null, false, true, 'location_required'],
            'fake location' => [0.0, 5.0, true, false, 'mock_location'],
            'weak signal' => [0.0, 500.0, false, false, 'location_inaccurate'],
            'too far' => [700.0, 5.0, false, false, 'too_far_from_stop'],
        ];
    }

    public function test_in_strict_mode_a_good_arrival_works_and_a_replay_from_afar_is_harmless(): void
    {
        $this->setting('courier_arrival_enforcement', 'strict');
        [$driver, , $stop] = $this->job();

        $ok = $this->arriveFrom($driver, $stop, 30);
        $this->assertSame('arrived', $ok->status);

        $replay = $this->arriveFrom($driver, $stop, 900); // the driver walked off; the arrival already stands
        $this->assertSame('arrived', $replay->status);
        $this->assertTrue((bool) $replay->arrival_verified);
    }

    // ---- the point: money needs a verified arrival -------------------------------------------

    public function test_an_unverified_arrival_earns_no_call_out_fee_when_the_job_fails(): void
    {
        [$driver, , $stop] = $this->job();
        $this->arriveFrom($driver, $stop, 5000); // "arrived" from across town
        $order = $stop->order;

        app(CourierStopService::class)->fail($driver, $stop->id, 'sender_unavailable');

        $order = CourierOrder::find($order->id);
        $this->assertSame('failed', $order->status);
        $this->assertEquals(0, $this->driverWallet($driver), 'no fee for a trip that was not made');
        $this->assertSame(0.0, (float) $order->callout_fee);
        $this->assertNotNull($order->settled_at, 'decided: nothing due');
    }

    public function test_a_verified_arrival_does_earn_it(): void
    {
        [$driver, $order, $stop] = $this->job();
        $this->arriveFrom($driver, $stop, 10);

        app(CourierStopService::class)->fail($driver, $stop->id, 'sender_unavailable');

        $this->assertGreaterThan(0, $this->driverWallet($driver));
    }

    public function test_upgrading_the_arrival_in_time_makes_the_fee_payable(): void
    {
        [$driver, $order, $stop] = $this->job();
        $this->arriveFrom($driver, $stop, 800);
        $this->arriveFrom($driver, $stop, 15); // moved closer and tapped again

        app(CourierStopService::class)->fail($driver, $stop->id, 'sender_unavailable');

        $this->assertGreaterThan(0, $this->driverWallet($driver));
    }

    public function test_the_failed_stop_itself_must_have_a_verified_arrival(): void
    {
        [$driver, $order, $pickup] = $this->job();
        $stops = app(CourierStopService::class);
        $this->arriveFrom($driver, $pickup, 5);          // verified at the pickup
        $stops->complete($driver, $pickup->id);
        $drop = $order->stops()->where('type', 'dropoff')->first();
        $this->arriveFrom($driver, $drop, 3000);          // but "arrived" at the drop-off from far away

        $stops->fail($driver, $drop->id, 'recipient_unavailable');

        $this->assertEquals(0, $this->driverWallet($driver), 'a verified pickup does not vouch for the drop-off');
    }

    /** @dataProvider cancellers */
    public function test_cancelling_after_an_unverified_arrival_earns_nothing(string $by): void
    {
        [$driver, $order, $stop] = $this->job();
        $this->arriveFrom($driver, $stop, 5000);

        app(CourierOrderService::class)->cancel($order, null, $by);

        $this->assertEquals(0, $this->driverWallet($driver));
        $this->assertSame(0.0, (float) CourierOrder::find($order->id)->callout_fee);
    }

    /** @dataProvider cancellers */
    public function test_cancelling_after_a_verified_arrival_pays(string $by): void
    {
        [$driver, $order, $stop] = $this->job();
        $this->arriveFrom($driver, $stop, 5);

        app(CourierOrderService::class)->cancel($order, null, $by);

        $this->assertGreaterThan(0, $this->driverWallet($driver));
    }

    public static function cancellers(): array
    {
        return ['dispatcher' => ['dispatcher'], 'customer' => ['customer']];
    }

    // ---- the HTTP endpoint and what admins/drivers see ---------------------------------------

    public function test_the_driver_endpoint_passes_the_position_through_and_reports_the_result(): void
    {
        $this->setting('courier-delivery-addon', '1');
        $userId = \DB::table('users')->insertGetId(['name' => 'Drv', 'mobile' => '9']);
        $driver = $this->makeDriver(['user_id' => $userId]);
        $order = app(CourierPoolService::class)->claim($driver, $this->createJob(['payment_method' => 'cash'])->id);
        $stop = $this->pickupOf($order);
        Sanctum::actingAs(\App\Models\User::findOrFail($userId));
        $url = "/api/v1/courier/driver/stops/{$stop->id}/arrive";

        $far = $this->postJson($url, ['latitude' => self::LAT + 0.01, 'longitude' => self::LNG, 'accuracy' => 5])->assertOk();
        $this->assertFalse($far->json('data.stop.arrival_verified'));
        $this->assertSame('too_far', $far->json('data.stop.arrival_check'));
        $this->assertEqualsWithDelta(1100, $far->json('data.stop.arrival_distance_m'), 20);

        $near = $this->postJson($url, ['latitude' => self::LAT, 'longitude' => self::LNG, 'accuracy' => 5])->assertOk();
        $this->assertTrue($near->json('data.stop.arrival_verified'), 'tapping again from the stop upgrades it');
    }

    public function test_the_endpoint_validates_the_position_and_reports_a_strict_refusal(): void
    {
        $this->setting('courier-delivery-addon', '1');
        $userId = \DB::table('users')->insertGetId(['name' => 'Drv', 'mobile' => '9']);
        $driver = $this->makeDriver(['user_id' => $userId]);
        $order = app(CourierPoolService::class)->claim($driver, $this->createJob(['payment_method' => 'cash'])->id);
        $stop = $this->pickupOf($order);
        Sanctum::actingAs(\App\Models\User::findOrFail($userId));
        $url = "/api/v1/courier/driver/stops/{$stop->id}/arrive";

        $this->postJson($url, ['latitude' => 200, 'longitude' => 0])->assertStatus(422)->assertJsonValidationErrors(['latitude']);
        $this->postJson($url, ['accuracy' => -5])->assertStatus(422)->assertJsonValidationErrors(['accuracy']);

        $this->setting('courier_arrival_enforcement', 'strict');
        $this->postJson($url, ['latitude' => self::LAT + 0.01, 'longitude' => self::LNG])
            ->assertStatus(422)->assertJsonPath('error_code', 'too_far_from_stop')->assertJsonPath('success', false);
        $this->assertSame('pending', $stop->fresh()->status);
    }

    public function test_the_admin_job_page_shows_how_each_arrival_checked_out(): void
    {
        $this->withoutMiddleware();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        [$driver, $order, $stop] = $this->job();
        $this->arriveFrom($driver, $stop, 400);

        $page = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->get("/courier/admin/orders/view/{$order->id}")->assertOk();

        $first = collect($page->json('props.order.stops'))->firstWhere('id', $stop->id);
        $this->assertFalse($first['arrival_verified']);
        $this->assertSame('too_far', $first['arrival_check']);
        $this->assertEqualsWithDelta(400, $first['arrival_distance_m'], 5);
    }

    public function test_the_settings_are_validated_and_saved(): void
    {
        $this->withoutMiddleware();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';

        $this->postJson('/courier/admin/settings', ['settings' => ['courier_arrival_enforcement' => 'maybe']])->assertStatus(422);
        $this->postJson('/courier/admin/settings', ['settings' => ['courier_arrival_radius_m' => 5]])->assertStatus(422);
        $this->postJson('/courier/admin/settings', ['settings' => ['courier_arrival_enforcement' => 'strict', 'courier_arrival_radius_m' => 80]])->assertOk();

        $this->assertTrue(app(\Modules\Courier\Services\CourierSettingsService::class)->arrivalIsStrict());
        $this->assertSame(80, app(\Modules\Courier\Services\CourierSettingsService::class)->arrivalRadiusM());
    }
}
