<?php

namespace Tests\Feature\Courier;

use App\Models\Driver\Cod\DriverCodBalance;
use App\Models\Payment\DriverWallet;
use App\Models\Payment\UserWalletHistory;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierParcel;
use Modules\Courier\Models\CourierSizeTier;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPartialRefundService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierZoneResolver;

/**
 * A job that completes with some parcels undelivered gives the customer back what belongs to those
 * parcels (size add-on + extra-stop fee, plus tax). Pricing used (seedPricing): extra stop = 15,
 * size S = 0, size L = 40 (parcels over 5 kg).
 */
class CourierPartialRefundTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->setting('food_cod_outstanding_limit', '100000');
        $this->setting('courier_partial_refund_enabled', '1');
        $this->setting('courier_service_tax_percent', '0');
    }

    /**
     * A pickup plus one drop-off per entry in $weights (kg each, one parcel per drop-off). Drops listed
     * in $fail are failed after arriving; all others are delivered.
     *
     * @param  list<float>  $weights
     * @param  list<int>  $fail  zero-based drop-off indexes
     */
    private function bookAndRun(array $weights, array $fail, array $overrides = [], $driver = null): CourierOrder
    {
        $driver ??= $this->makeDriver();
        $payload = $this->jobPayload($overrides);
        $payload['stops'] = [['type' => 'pickup', 'address' => 'P', 'latitude' => 12.90, 'longitude' => 77.60]];
        $payload['parcels'] = [];
        foreach ($weights as $i => $kg) {
            $payload['stops'][] = ['type' => 'dropoff', 'address' => 'D'.($i + 1), 'latitude' => 12.91 + $i * 0.01, 'longitude' => 77.60];
            $payload['parcels'][] = ['pickup_index' => 0, 'dropoff_index' => $i + 1, 'weight_kg' => $kg];
        }

        $order = app(CourierOrderService::class)->create($payload);
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        $stops = app(CourierStopService::class);
        $stops->arrive($driver, $claimed->stops[0]->id);
        $stops->complete($driver, $claimed->stops[0]->id);
        foreach ($claimed->stops->where('type', 'dropoff')->values() as $i => $drop) {
            $stops->arrive($driver, $drop->id);
            in_array($i, $fail, true)
                ? $stops->fail($driver, $drop->id, 'recipient_unavailable')
                : $stops->complete($driver, $drop->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);
        }

        return CourierOrder::find($order->id);
    }

    private function refunds()
    {
        return UserWalletHistory::query()->where('remarks', 'courier_partial_refund');
    }

    private function driverWallet($driver): float
    {
        return (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance');
    }

    public function test_the_customer_gets_back_the_size_addon_and_extra_stop_fee_of_what_did_not_arrive(): void
    {
        $customer = $this->makeCustomer(1000);

        $order = $this->bookAndRun([2, 8], fail: [1], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);

        $this->assertSame('completed', $order->status, 'one parcel did arrive');
        $this->assertEquals(40 + 15, $order->partial_refund_amount, 'the heavy parcel\'s L add-on (40) + one extra-stop fee (15)');
        $this->assertSame(1, $order->partial_refund_parcels);
        $this->assertSame('paid', $order->partial_refund_status);
        $this->assertEqualsWithDelta(1000 - (float) $order->total_price + 55, $this->walletBalance($customer->id), 0.01);
        $row = $this->refunds()->sole();
        $this->assertTrue((bool) $row->is_credit);
        $this->assertSame($order->id, $row->transaction_id);
        $this->assertEquals(55, $row->amount);
    }

    public function test_a_delivered_heavy_parcel_keeps_its_size_addon_when_a_light_one_fails(): void
    {
        $customer = $this->makeCustomer(1000);

        $order = $this->bookAndRun([8, 2], fail: [1], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);

        $this->assertEquals(15, $order->partial_refund_amount, 'only the failed stop\'s fee; the delivered L parcel\'s 40 stays charged');
        $this->assertEquals(40, $order->size_fare, 'the customer was charged the add-on for the heavy parcel that arrived');
    }

    public function test_tax_on_the_refunded_charges_is_returned_too(): void
    {
        $this->setting('courier_service_tax_percent', '10');
        $customer = $this->makeCustomer(1000);

        $order = $this->bookAndRun([2, 8], fail: [1], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);

        $this->assertEqualsWithDelta(55 * 1.10, (float) $order->partial_refund_amount, 0.01);
    }

    public function test_a_small_parcel_only_gives_back_the_extra_stop_fee(): void
    {
        $customer = $this->makeCustomer(1000);

        $order = $this->bookAndRun([2, 2], fail: [0], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);

        $this->assertEquals(15, $order->partial_refund_amount, 'size S costs nothing extra, so only the stop fee');
    }

    public function test_the_refund_grows_with_each_failed_stop(): void
    {
        $customer = $this->makeCustomer(1000);

        $order = $this->bookAndRun([2, 8, 8, 2], fail: [1, 2], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);

        // two heavy parcels (2 x 40) + two failed stops (2 x 15); 5 stops => 3 extra stops of 15 each
        $this->assertEquals(80 + 30, $order->partial_refund_amount);
        $this->assertSame(2, $order->partial_refund_parcels);
    }

    public function test_the_driver_still_gets_their_full_normal_pay(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();

        $order = $this->bookAndRun([2, 8], fail: [1], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet'], driver: $driver);

        $this->assertEqualsWithDelta((float) $order->driver_amount, $this->driverWallet($driver), 0.001, 'the platform bears the refund, not the driver');
    }

    public function test_a_cash_paid_job_refunds_to_the_wallet_and_leaves_the_cash_ledger_alone(): void
    {
        $customer = $this->makeCustomer(0);
        $driver = $this->makeDriver();

        $order = $this->bookAndRun([2, 8], fail: [1], overrides: ['user_id' => $customer->id, 'payment_method' => 'cash'], driver: $driver);

        $this->assertEquals(55, $this->walletBalance($customer->id), 'credited even though they paid cash');
        $owed = (float) DriverCodBalance::where('driver_id', $driver->id)->value('outstanding_amount');
        $this->assertEqualsWithDelta((float) $order->total_price - (float) $order->driver_amount, $owed, 0.01,
            'the driver collected the full cash fee, so what they owe is unchanged');
    }

    public function test_the_refund_uses_what_the_customer_was_charged_not_todays_tier_price(): void
    {
        $customer = $this->makeCustomer(1000);
        $payload = $this->jobPayload(['user_id' => $customer->id, 'payment_method' => 'wallet']);
        $payload['stops'] = [
            ['type' => 'pickup', 'address' => 'P', 'latitude' => 12.90, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D1', 'latitude' => 12.91, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D2', 'latitude' => 12.92, 'longitude' => 77.60],
        ];
        $payload['parcels'] = [['pickup_index' => 0, 'dropoff_index' => 1, 'weight_kg' => 2], ['pickup_index' => 0, 'dropoff_index' => 2, 'weight_kg' => 8]];
        $order = app(CourierOrderService::class)->create($payload);
        $this->assertEquals(40, CourierParcel::where('courier_order_id', $order->id)->orderByDesc('size_fare')->value('size_fare'));

        CourierSizeTier::where('code', 'L')->update(['fare_amount' => 999]); // an admin edits the price afterwards

        $driver = $this->makeDriver();
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        $stops = app(CourierStopService::class);
        $stops->arrive($driver, $claimed->stops[0]->id);
        $stops->complete($driver, $claimed->stops[0]->id);
        $stops->arrive($driver, $claimed->stops[1]->id);
        $stops->complete($driver, $claimed->stops[1]->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);
        $stops->arrive($driver, $claimed->stops[2]->id);
        $stops->fail($driver, $claimed->stops[2]->id, 'recipient_unavailable');

        $this->assertEquals(40 + 15, CourierOrder::find($order->id)->partial_refund_amount, 'not 999 + 15');
    }

    public function test_nothing_is_owed_when_everything_arrived_or_the_feature_is_off(): void
    {
        $customer = $this->makeCustomer(1000);

        $allGood = $this->bookAndRun([2, 8], fail: [], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);
        $this->assertSame('none', $allGood->partial_refund_status);
        $this->assertSame(0, $this->refunds()->count());

        $this->setting('courier_partial_refund_enabled', '0');
        $off = $this->bookAndRun([2, 8], fail: [1], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);
        $this->assertSame('none', $off->partial_refund_status);
        $this->assertSame(0, $this->refunds()->count());
    }

    public function test_a_fully_failed_job_is_the_other_policy_not_this_one(): void
    {
        $customer = $this->makeCustomer(1000);

        $order = $this->bookAndRun([2], fail: [0], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);

        $this->assertSame('failed', $order->status);
        $this->assertNull($order->partial_refund_status);
        $this->assertSame(0, $this->refunds()->count());
        $this->assertEquals(1000, $this->walletBalance($customer->id), 'refunded in full by the failed-job rule instead');
    }

    public function test_it_can_only_be_paid_once(): void
    {
        $customer = $this->makeCustomer(1000);
        $order = $this->bookAndRun([2, 8], fail: [1], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);
        $balance = $this->walletBalance($customer->id);
        $service = app(CourierPartialRefundService::class);

        $this->assertSame(0.0, $service->compensate($order->fresh()), 'already decided');
        CourierOrder::query()->whereKey($order->id)->update(['partial_refund_status' => null]); // even if the marker were lost
        $this->assertSame(0.0, $service->compensate($order->fresh()));

        $this->assertEquals($balance, $this->walletBalance($customer->id));
        $this->assertSame(1, $this->refunds()->count());
    }

    public function test_the_refund_can_never_exceed_what_the_customer_paid(): void
    {
        $customer = $this->makeCustomer(1000);
        $order = $this->bookAndRun([2, 8], fail: [], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);
        CourierParcel::query()->where('courier_order_id', $order->id)->update(['size_fare' => 9999, 'status' => 'failed']);
        CourierOrder::query()->whereKey($order->id)->update(['partial_refund_status' => null]);

        $result = app(CourierPartialRefundService::class)->amountFor($order->fresh());

        $this->assertEqualsWithDelta((float) $order->total_price, $result['amount'], 0.001);
    }

    public function test_a_walk_in_booking_is_flagged_for_an_admin_who_then_marks_it_done(): void
    {
        $order = $this->bookAndRun([2, 8], fail: [1], overrides: ['payment_method' => 'cash']); // no user_id

        $this->assertSame('manual', $order->partial_refund_status);
        $this->assertEquals(55, $order->partial_refund_amount);
        $this->assertSame(0, $this->refunds()->count(), 'no wallet to credit');

        $paid = app(CourierPartialRefundService::class)->markPaidManually($order, 'cash returned at counter');
        $this->assertSame('paid', $paid->partial_refund_status);
        $this->assertSame('cash returned at counter', $paid->partial_refund_note);

        try {
            app(CourierPartialRefundService::class)->markPaidManually($paid, 'again');
            $this->fail('A second manual refund must be refused');
        } catch (CourierException $e) {
            $this->assertSame('refund_not_changeable', $e->errorCode);
        }
    }

    public function test_a_wallet_refund_cannot_be_marked_paid_by_hand(): void
    {
        $order = $this->bookAndRun([2, 8], fail: [1], overrides: ['user_id' => $this->makeCustomer(0)->id, 'payment_method' => 'cash']);

        $this->expectException(CourierException::class);
        app(CourierPartialRefundService::class)->markPaidManually($order, 'sneaky');
    }

    public function test_the_manual_refund_action_is_admin_only_and_works_over_http(): void
    {
        $this->assertTrue(Route::has('courier.admin.orders.refund.mark-paid'));
        $this->assertFalse(Route::has('courier.pro.orders.refund.mark-paid'));
        $this->assertContains('courier_admin', Route::getRoutes()->getByName('courier.admin.orders.refund.mark-paid')->gatherMiddleware());

        $this->withoutMiddleware();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $order = $this->bookAndRun([2, 8], fail: [1], overrides: ['payment_method' => 'cash']);

        $this->postJson("/courier/admin/orders/{$order->id}/partial-refund/mark-paid", [])->assertStatus(422); // note required
        $this->postJson("/courier/admin/orders/{$order->id}/partial-refund/mark-paid", ['note' => 'done'])->assertOk();
        $this->assertSame('paid', $order->fresh()->partial_refund_status);
        $this->postJson("/courier/admin/orders/{$order->id}/partial-refund/mark-paid", ['note' => 'again'])
            ->assertStatus(409)->assertJsonPath('error_code', 'refund_not_changeable');
    }

    public function test_an_error_never_blocks_the_delivery_and_the_sweep_recovers(): void
    {
        $flaky = new class extends CourierPartialRefundService {
            public bool $fail = true;

            public function compensate(CourierOrder $order): float
            {
                if ($this->fail) {
                    throw new \RuntimeException('wallet down');
                }

                return parent::compensate($order);
            }
        };
        $this->app->instance(CourierPartialRefundService::class, $flaky);
        $customer = $this->makeCustomer(1000);

        $order = $this->bookAndRun([2, 8], fail: [1], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);

        $this->assertSame('completed', $order->status, 'the driver still finished the job');
        $this->assertNull($order->partial_refund_status);

        $this->assertSame(0, $flaky->compensatePending(), 'too fresh to race the request');
        $flaky->fail = false;
        CourierOrder::query()->update(['updated_at' => now()->subMinutes(5)]);
        $this->assertSame(1, $flaky->compensatePending());
        $this->assertEquals(55, $order->fresh()->partial_refund_amount);
    }

    public function test_the_command_reports_what_it_compensated(): void
    {
        $this->setting('courier-delivery-addon', '1');
        $customer = $this->makeCustomer(1000);
        $order = $this->bookAndRun([2, 8], fail: [1], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);
        // a refund that never happened
        UserWalletHistory::query()->where('remarks', 'courier_partial_refund')->delete();
        \App\Models\Payment\UserWallet::query()->where('user_id', $customer->id)->update(['amount_balance' => 0]);
        CourierOrder::query()->whereKey($order->id)->update(['partial_refund_status' => null, 'updated_at' => now()->subHour()]);

        $this->artisan('courier:settle-pending')->expectsOutputToContain('compensated 1 partly-failed job')->assertSuccessful();

        $this->assertEquals(55, $this->walletBalance($customer->id));
    }

    public function test_the_customer_can_see_the_refund_that_was_paid(): void
    {
        $this->setting('courier-delivery-addon', '1');
        \DB::table('zones')->insert(['id' => 'z1', 'name' => 'C', 'active' => true]);
        $this->app->instance(CourierZoneResolver::class, new class extends CourierZoneResolver {
            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return 'z1';
            }
        });
        $customer = $this->makeCustomer(1000);
        Sanctum::actingAs($customer);
        $order = $this->bookAndRun([2, 8], fail: [1], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);

        $mine = $this->getJson("/api/v1/courier/orders/{$order->id}")->assertOk()->json('data.partial_refund');
        $this->assertEquals(55, $mine['amount']);
        $this->assertSame(1, $mine['parcels']);
        $this->assertNotNull($mine['refunded_at']);

        $clean = $this->bookAndRun([2, 2], fail: [], overrides: ['user_id' => $customer->id, 'payment_method' => 'wallet']);
        $this->assertNull($this->getJson("/api/v1/courier/orders/{$clean->id}")->json('data.partial_refund'));
    }

    public function test_the_admin_sees_a_manual_refund_on_the_job_page_and_the_dashboard(): void
    {
        $this->withoutMiddleware();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $manual = $this->bookAndRun([2, 8], fail: [1], overrides: ['payment_method' => 'cash']);

        $admin = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->get("/courier/admin/orders/view/{$manual->id}")->assertOk();
        $this->assertSame('manual', $admin->json('props.order.partial_refund.status'));
        $this->assertFalse($admin->json('props.order.partial_refund.customer_has_wallet'));
        $this->assertEquals(55, $admin->json('props.order.partial_refund.amount'));

        $stats = $this->getJson('/courier/admin/dashboard/stats')->assertOk();
        $this->assertSame(1, $stats->json('partial_refunds_manual.count'));
        $this->assertEquals(55, $stats->json('partial_refunds_manual.amount'));
    }

    public function test_a_customer_does_not_see_a_manual_refund_that_is_still_owed(): void
    {
        $order = $this->bookAndRun([2, 8], fail: [1], overrides: ['payment_method' => 'cash']);

        $payload = \Modules\Courier\Support\CourierCustomerPresenter::detail($order->fresh());

        $this->assertNull($payload['partial_refund'], 'only a refund that has actually been paid is shown');
    }
}
