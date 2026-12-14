<?php

namespace Tests\Feature\Courier;

use Laravel\Sanctum\Sanctum;
use Modules\Courier\Http\Controllers\Web\CourierTrackingController;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierTrackingService;
use Modules\Courier\Services\CourierZoneResolver;

class CourierTrackingTest extends CourierTestCase
{
    private const ZONE = '11111111-1111-1111-1111-111111111111';

    private array $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        // The asset-version handshake is not under test; the page component and props are.
        $this->withoutMiddleware(\App\Http\Middleware\HandleInertiaRequests::class);
        $this->setting('courier-delivery-addon', '1');
        $this->setting('food_cod_outstanding_limit', '1000');
        \DB::table('zones')->insert(['id' => self::ZONE, 'name' => 'Central', 'active' => true]);
        $this->seedPricing();
        $this->app->instance(CourierZoneResolver::class, new class extends CourierZoneResolver {
            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return '11111111-1111-1111-1111-111111111111';
            }
        });
        // The landing site's header/footer tables are not part of the courier test schema, and the page
        // wrapper is not what is under test here: stand in an empty one.
        $this->app->bind(CourierTrackingController::class, fn ($app) => new class($app->make(CourierTrackingService::class)) extends CourierTrackingController {
            protected function shell(\Illuminate\Http\Request $request): array
            {
                return ['selectedLocale' => 'en'];
            }
        });
    }

    private function job(?string $dropMobile = '+91 98450 12345'): CourierOrder
    {
        $payload = $this->jobPayload();
        $payload['stops'][0] += ['contact_mobile' => '9000000001', 'instructions' => 'Gate code 4411'];
        $payload['stops'][1] += ['contact_mobile' => $dropMobile];

        return app(CourierOrderService::class)->create($payload + ['payment_method' => 'cash']);
    }

    private function advance(CourierOrder $order, bool $complete = false): array
    {
        $driver = $this->makeDriver(['name' => 'Asha Rao', 'mobile' => '9845099999']);
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        if ($complete) {
            $stops = app(CourierStopService::class);
            foreach ($claimed->stops as $s) {
                $stops->arrive($driver, $s->id);
                $stops->complete($driver, $s->id, $s->type === 'dropoff' ? [['type' => 'photo', 'file_path' => 'p.jpg']] : []);
            }
        }

        return [CourierOrder::find($order->id), $driver];
    }

    // ---- the link ---------------------------------------------------------------------------

    public function test_every_job_gets_its_own_long_random_tracking_secret(): void
    {
        $a = $this->job();
        $b = $this->job();

        $this->assertSame(32, strlen($a->tracking_token));
        $this->assertNotSame($a->tracking_token, $b->tracking_token);
    }

    public function test_the_customer_detail_carries_the_share_link_unless_tracking_is_off(): void
    {
        $me = $this->makeCustomer(1000);
        Sanctum::actingAs($me);
        $order = app(CourierOrderService::class)->create($this->jobPayload() + ['user_id' => $me->id, 'payment_method' => 'cash']);

        $url = $this->getJson("/api/v1/courier/orders/{$order->id}")->assertOk()->json('data.tracking_url');
        $this->assertSame(url('/track/'.$order->tracking_token), $url);

        $this->setting('courier_public_tracking_enabled', '0');
        $this->assertNull($this->getJson("/api/v1/courier/orders/{$order->id}")->json('data.tracking_url'));
    }

    // ---- the public timeline ----------------------------------------------------------------

    public function test_the_public_json_follows_the_job_and_shows_only_a_first_name(): void
    {
        $order = $this->job();

        $open = $this->getJson("/track/{$order->tracking_token}/data")->assertOk()->json('data');
        $this->assertSame('searching', $open['stage']);
        $this->assertTrue($open['is_active']);
        $this->assertSame(['placed'], array_column($open['timeline'], 'key'));
        $this->assertNull($open['driver_first_name']);

        [$assigned] = $this->advance($order);
        $data = $this->getJson("/track/{$assigned->tracking_token}/data")->assertOk()->json('data');
        $this->assertSame('driver_assigned', $data['stage']);
        $this->assertSame('Asha', $data['driver_first_name']);
        $this->assertSame(['placed', 'driver_assigned'], array_column($data['timeline'], 'key'));
    }

    public function test_a_delivered_job_shows_every_milestone_and_progress(): void
    {
        [$done] = $this->advance($this->job(), complete: true);

        $data = $this->getJson("/track/{$done->tracking_token}/data")->assertOk()->json('data');

        $this->assertSame('delivered', $data['stage']);
        $this->assertFalse($data['is_active']);
        $this->assertSame(['placed', 'driver_assigned', 'pickup_done', 'dropoff_done'], array_column($data['timeline'], 'key'));
        $this->assertSame([1, 1], [$data['dropoffs_done'], $data['dropoffs_total']]);
    }

    public function test_the_public_payload_leaks_nothing_private(): void
    {
        [$order] = $this->advance($this->job());

        $json = $this->get("/track/{$order->tracking_token}/data")->getContent();

        foreach (['9000000001', '98450', '9845099999', 'Gate code', 'Rao', 'latitude', 'longitude', 'otp', 'total_price', 'driver_amount', 'cod_amount', 'Sender', 'Recipient', 'user_id', 'tracking_token'] as $secret) {
            $this->assertStringNotContainsString($secret, $json, "the public timeline leaked $secret");
        }
    }

    public function test_the_shared_page_renders_the_found_state_and_a_plain_missing_state(): void
    {
        $order = $this->job();

        $found = $this->get("/track/{$order->tracking_token}", $this->inertia)->assertOk()->json();
        $this->assertSame('pages/landingpage/track', $found['component']);
        $this->assertSame('found', $found['props']['state']);
        $this->assertSame($order->order_no, $found['props']['tracking']['order_no']);
        $this->assertSame($order->tracking_token, $found['props']['token']);

        $missing = $this->get('/track/'.str_repeat('x', 32), $this->inertia)->assertOk()->json('props');
        $this->assertSame('missing', $missing['state']);
        $this->assertNull($missing['tracking']);
        $this->getJson('/track/'.str_repeat('x', 32).'/data')->assertStatus(404)->assertJsonPath('error_code', 'tracking_unavailable');
    }

    public function test_switching_tracking_off_closes_every_link(): void
    {
        $order = $this->job();
        $this->setting('courier_public_tracking_enabled', '0');

        $this->getJson("/track/{$order->tracking_token}/data")->assertStatus(404);
        $this->assertSame('missing', $this->get("/track/{$order->tracking_token}", $this->inertia)->json('props.state'));
    }

    public function test_a_closed_job_stays_viewable_for_a_while_and_then_the_link_goes_quiet(): void
    {
        [$done] = $this->advance($this->job(), complete: true);
        $done->forceFill(['settled_at' => now()->subDays(3)])->save();
        $this->getJson("/track/{$done->tracking_token}/data")->assertOk();

        $done->forceFill(['settled_at' => now()->subDays(8)])->save();
        $this->getJson("/track/{$done->tracking_token}/data")->assertStatus(404);

        $this->setting('courier_tracking_expiry_days', '0'); // never expire
        $this->getJson("/track/{$done->tracking_token}/data")->assertOk();

        // An open job never expires, however old.
        $open = $this->job();
        CourierOrder::query()->whereKey($open->id)->update(['created_at' => now()->subDays(30), 'updated_at' => now()->subDays(30)]);
        $this->setting('courier_tracking_expiry_days', '7');
        $this->getJson("/track/{$open->tracking_token}/data")->assertOk();
    }

    public function test_a_cancelled_job_shows_cancelled(): void
    {
        $order = $this->job();
        app(CourierOrderService::class)->cancel($order);

        $data = $this->getJson("/track/{$order->tracking_token}/data")->assertOk()->json('data');

        $this->assertSame('cancelled', $data['stage']);
        $this->assertSame(['placed', 'cancelled'], array_column($data['timeline'], 'key'));
    }

    // ---- look-up by number + phone ----------------------------------------------------------

    public function test_a_number_and_a_phone_on_the_job_find_the_link_however_the_phone_is_typed(): void
    {
        $order = $this->job('+91 98450 12345');
        $service = app(CourierTrackingService::class);

        foreach (['9845012345', '+91 98450-12345', '098450 12345', '(+91) 9845012345'] as $typed) {
            $res = $this->postJson('/track/lookup', ['order_no' => strtolower($order->order_no), 'phone' => $typed])->assertOk();
            $this->assertSame('/track/'.$order->tracking_token, $res->json('url'), "typed as $typed");
        }
        // The pickup contact works too.
        $this->postJson('/track/lookup', ['order_no' => $order->order_no, 'phone' => '9000000001'])->assertOk();
        $this->assertNull($service->lookup($order->order_no, '9999999999'));
    }

    public function test_a_wrong_number_or_phone_gets_the_same_answer_and_short_fragments_are_refused(): void
    {
        $order = $this->job('+91 98450 12345');

        $wrongPhone = $this->postJson('/track/lookup', ['order_no' => $order->order_no, 'phone' => '9111111111'])->assertStatus(404);
        $wrongNo = $this->postJson('/track/lookup', ['order_no' => 'NOPE-1', 'phone' => '9845012345'])->assertStatus(404);
        $this->assertSame($wrongPhone->json(), $wrongNo->json(), 'a miss never says which half was wrong');

        $this->postJson('/track/lookup', ['order_no' => $order->order_no, 'phone' => '12345'])->assertStatus(404);
        $this->postJson('/track/lookup', ['order_no' => $order->order_no])->assertStatus(422);
    }

    public function test_lookups_are_rate_limited(): void
    {
        $order = $this->job();
        $last = null;
        for ($i = 0; $i < 9; $i++) {
            $last = $this->postJson('/track/lookup', ['order_no' => $order->order_no, 'phone' => '9111111111']);
        }

        $last->assertStatus(429);
    }

    public function test_the_lookup_form_page_renders_for_anyone(): void
    {
        $props = $this->get('/track', $this->inertia)->assertOk()->json();

        $this->assertSame('pages/landingpage/track', $props['component']);
        $this->assertSame('form', $props['props']['state']);
    }
}
