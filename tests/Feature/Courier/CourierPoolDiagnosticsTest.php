<?php

namespace Tests\Feature\Courier;

use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierPoolSkip;
use Modules\Courier\Services\CourierPoolDiagnostics;
use Modules\Courier\Services\CourierPoolService;

/**
 * The diagnostics must say "everything passes" exactly when the real pool list includes the job,
 * and name the failing check otherwise.
 */
class CourierPoolDiagnosticsTest extends CourierTestCase
{
    private const LAT = 12.9;
    private const LNG = 77.6;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
    }

    private function failed(CourierOrder $order, $driver, float $lat = self::LAT, float $lng = self::LNG): array
    {
        $rows = app(CourierPoolDiagnostics::class)->explain($order->fresh(), $driver->fresh(), $lat, $lng);

        return array_values(array_map(fn ($r) => $r['check'], array_filter($rows, fn ($r) => ! $r['ok'])));
    }

    private function listed(CourierOrder $order, $driver, float $lat = self::LAT, float $lng = self::LNG): bool
    {
        return app(CourierPoolService::class)->poolFor($driver->fresh(), $lat, $lng)->contains('id', $order->id);
    }

    private function agree(CourierOrder $order, $driver, array $expectFailing, float $lat = self::LAT, float $lng = self::LNG): void
    {
        $this->assertSame($expectFailing, $this->failed($order, $driver, $lat, $lng));
        $this->assertSame($expectFailing === [], $this->listed($order, $driver, $lat, $lng), 'diagnostics and the real list disagree');
    }

    public function test_a_visible_job_passes_every_check(): void
    {
        $this->agree($this->createJob(), $this->makeDriver(), []);
    }

    public function test_a_phone_too_far_away_is_named(): void
    {
        $this->agree($this->createJob(), $this->makeDriver(), ['Phone is within the pool radius'], 13.5, 77.6);
    }

    public function test_an_expired_job_is_named(): void
    {
        $order = $this->createJob();
        CourierOrder::whereKey($order->id)->update(['pool_expires_at' => now()->subMinute()]);

        $this->agree($order, $this->makeDriver(), ['Pool time has not run out']);
    }

    public function test_a_driver_who_has_not_switched_courier_on_is_named(): void
    {
        $this->agree($this->createJob(), $this->makeDriver(['accepts_courier_delivery' => 0]), ["Driver has switched on courier jobs"]);
    }

    public function test_a_taxi_only_driver_is_named(): void
    {
        $this->agree($this->createJob(), $this->makeDriver(['transport_type' => 'taxi']), ["Driver's transport type is delivery or both"]);
    }

    public function test_an_unapproved_driver_is_named(): void
    {
        $this->agree($this->createJob(), $this->makeDriver(['approve' => 0]), ['Driver is active and approved']);
    }

    public function test_a_job_for_another_vehicle_type_is_named(): void
    {
        $order = $this->createJob();
        CourierOrder::whereKey($order->id)->update(['vehicle_type_id' => 'truck']);

        $this->agree($order, $this->makeDriver(), ['Job accepts this vehicle type']);
    }

    public function test_a_skipped_job_is_named(): void
    {
        $order = $this->createJob();
        $driver = $this->makeDriver();
        CourierPoolSkip::query()->create(['courier_order_id' => $order->id, 'driver_id' => $driver->id]);

        $this->agree($order, $driver, ['Driver has not skipped it']);
    }

    public function test_a_claimed_job_is_named(): void
    {
        $order = $this->createJob();
        app(CourierPoolService::class)->claim($this->makeDriver(), $order->id);

        $failed = $this->failed($order, $this->makeDriver());

        $this->assertContains('Job is in the pool', $failed);
        $this->assertContains('Nobody has claimed it', $failed);
    }

    public function test_the_courier_switch_off_in_settings_is_named(): void
    {
        $this->setting('courier_show_on_driver_app', '0');

        $this->agree($this->createJob(), $this->makeDriver(), ['Courier is shown on the driver app']);
    }

    public function test_without_a_phone_position_the_distance_check_asks_for_one(): void
    {
        $order = $this->createJob();
        $rows = app(CourierPoolDiagnostics::class)->explain($order, $this->makeDriver());

        $last = end($rows);
        $this->assertFalse($last['ok']);
        $this->assertStringContainsString('--lat', $last['detail']);
    }

    public function test_the_command_reports_in_plain_words(): void
    {
        $order = $this->createJob();
        $driver = $this->makeDriver(['accepts_courier_delivery' => 0]);

        $this->artisan('courier:why-not-visible', ['order' => $order->order_no, 'driver' => $driver->id, '--lat' => self::LAT, '--lng' => self::LNG])
            ->expectsOutputToContain('Driver has switched on courier jobs')
            ->expectsOutputToContain('1 check(s) failed')
            ->assertSuccessful();

        $this->artisan('courier:why-not-visible', ['order' => 'nope', 'driver' => $driver->id])->assertFailed();
    }
}
