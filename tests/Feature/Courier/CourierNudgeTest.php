<?php

namespace Tests\Feature\Courier;

use App\Jobs\Notifications\SendPushNotification;
use App\Models\Admin\Driver;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Modules\Courier\Services\CourierDriverNudgeService;
use Modules\Courier\Services\CourierPoolService;

class CourierNudgeTest extends CourierTestCase
{
    private const ZONE = '22222222-2222-2222-2222-222222222222';
    private const CITY = 'city-1';

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Bus::fake([SendPushNotification::class]);
        $this->seedPricing();
        \DB::table('zones')->insert(['id' => self::ZONE, 'name' => 'Central', 'active' => true, 'service_location_id' => self::CITY]);
    }

    /** A driver in the city with a push token, unless overridden. */
    private function pushable(array $overrides = []): Driver
    {
        $userId = \DB::table('users')->insertGetId(['name' => 'D', 'mobile' => (string) random_int(100000, 999999), 'fcm_token' => 'tok'.uniqid()]);

        return $this->makeDriver($overrides + ['user_id' => $userId, 'service_location_id' => self::CITY, 'available' => 1]);
    }

    private function job(array $overrides = [])
    {
        return $this->createJob($overrides + ['zone_id' => self::ZONE]);
    }

    private function pushedTo(): array
    {
        $recipients = [];
        Bus::assertDispatched(SendPushNotification::class, function ($job) use (&$recipients) {
            $recipients[] = (fn () => $this->user->id)->call($job);

            return true;
        });

        return $recipients;
    }

    public function test_publishing_a_job_pings_eligible_online_drivers_in_its_city(): void
    {
        $in = $this->pushable();
        $this->job();

        Bus::assertDispatchedTimes(SendPushNotification::class, 1);
        $this->assertSame([$in->user_id], $this->pushedTo());
    }

    public function test_the_push_carries_what_the_app_needs_to_refresh(): void
    {
        $this->pushable();
        $order = $this->job();

        Bus::assertDispatched(SendPushNotification::class, function ($job) use ($order) {
            $data = (fn () => $this->data)->call($job);

            return $data['push_type'] === 'courier_pool' && $data['courier_order_id'] === $order->id;
        });
    }

    public function test_only_drivers_who_could_actually_take_it_are_pinged(): void
    {
        $this->pushable(); // the one valid recipient
        $this->pushable(['available' => 0]);                       // offline
        $this->pushable(['accepts_courier_delivery' => 0]);        // opted out
        $this->pushable(['active' => 0]);                          // inactive
        $this->pushable(['service_location_id' => 'other-city']);  // wrong city
        $noToken = $this->pushable();
        \DB::table('users')->where('id', $noToken->user_id)->update(['fcm_token' => null]); // no device

        $this->job();

        Bus::assertDispatchedTimes(SendPushNotification::class, 1);
    }

    public function test_drivers_at_their_job_limit_or_carrying_a_passenger_are_left_alone(): void
    {
        $this->setting('courier_max_active_jobs_per_driver', '1');
        $full = $this->pushable();
        app(CourierPoolService::class)->claim($full, $this->createJob()->id);
        $busy = $this->pushable();
        \DB::table('requests')->insert(['id' => 'r1', 'driver_id' => $busy->id, 'transport_type' => 'taxi', 'is_trip_start' => 1]);
        $free = $this->pushable();
        Bus::fake([SendPushNotification::class]); // forget pings from setup jobs

        $this->job();

        $this->assertSame([$free->user_id], $this->pushedTo());
    }

    public function test_cash_jobs_do_not_ping_drivers_blocked_for_owing_cash(): void
    {
        $this->setting('food_cod_outstanding_limit', '100');
        $blocked = $this->pushable();
        \App\Models\Driver\Cod\DriverCodBalance::query()->create(['driver_id' => $blocked->id, 'outstanding_amount' => 150, 'lifetime_collected' => 150, 'lifetime_remitted' => 0, 'cod_blocked_at' => now()]);
        $clear = $this->pushable();

        $this->job(['payment_method' => 'cash']);

        $this->assertSame([$clear->user_id], $this->pushedTo());
    }

    public function test_a_driver_is_pinged_at_most_once_per_quiet_window(): void
    {
        $this->setting('courier_push_cooldown_minutes', '3');
        $this->pushable();

        $this->job();
        $this->job();
        $this->job();

        Bus::assertDispatchedTimes(SendPushNotification::class, 1);

        Cache::flush(); // window over
        $this->job();
        Bus::assertDispatchedTimes(SendPushNotification::class, 2);
    }

    public function test_one_job_pings_at_most_the_configured_number_of_drivers(): void
    {
        $this->setting('courier_push_max_drivers', '3');
        foreach (range(1, 8) as $_) {
            $this->pushable();
        }

        $this->job();

        Bus::assertDispatchedTimes(SendPushNotification::class, 3);
    }

    public function test_drivers_who_hid_the_job_are_not_pinged_about_it_again(): void
    {
        $skipper = $this->pushable();
        $order = $this->job();
        Bus::fake([SendPushNotification::class]);
        Cache::flush();
        app(CourierPoolService::class)->skip($skipper, $order->id);

        $count = app(CourierDriverNudgeService::class)->nudge($order);

        $this->assertSame(0, $count);
        Bus::assertNothingDispatched();
    }

    public function test_widening_pings_again_for_the_new_ring(): void
    {
        $this->setting('courier_push_cooldown_minutes', '0'); // no quiet time, to isolate widening
        $this->setting('courier_pool_max_radius_km', '12');
        $this->setting('courier_pool_radius_step_km', '5');
        $this->pushable();
        $order = $this->job();
        Bus::assertDispatchedTimes(SendPushNotification::class, 1);

        \Modules\Courier\Models\CourierOrder::query()->whereKey($order->id)->update(['pool_widen_at' => now()->subMinute()]);
        app(CourierPoolService::class)->widenStale();

        Bus::assertDispatchedTimes(SendPushNotification::class, 2);
    }

    public function test_it_can_be_switched_off_and_needs_a_known_city(): void
    {
        $this->pushable();
        $this->setting('courier_push_enabled', '0');
        $this->job();
        Bus::assertNothingDispatched();

        $this->setting('courier_push_enabled', '1');
        $this->createJob(); // no zone on the job -> no city to target
        Bus::assertNothingDispatched();
    }

    public function test_a_push_failure_never_breaks_booking(): void
    {
        $this->pushable();
        Bus::swap(new class {
            public function __call($name, $args)
            {
                throw new \RuntimeException('queue down');
            }
        });

        $order = $this->job();

        $this->assertSame('pooled', $order->fresh()->status, 'the customer still gets their job');
    }
}
