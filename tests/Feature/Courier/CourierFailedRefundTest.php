<?php

namespace Tests\Feature\Courier;

use App\Models\Driver\Cod\DriverCashLedger;
use App\Models\Payment\DriverWallet;
use App\Models\Payment\UserWalletHistory;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierEarningsService;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPaymentService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierZoneResolver;

/**
 * A job that ends with nothing delivered gives the customer a prepaid fee back, in full.
 * Cash was never taken (it is collected on delivery), the driver earns nothing, and a job where
 * at least one parcel arrived is NOT refunded.
 */
class CourierFailedRefundTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
    }

    private function twoDropoffPayload(array $overrides = []): array
    {
        $payload = $this->jobPayload($overrides);
        $payload['stops'] = [
            ['type' => 'pickup', 'address' => 'P', 'latitude' => 12.90, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D1', 'latitude' => 12.92, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D2', 'latitude' => 12.94, 'longitude' => 77.60],
        ];
        $payload['parcels'] = [['pickup_index' => 0, 'dropoff_index' => 1], ['pickup_index' => 0, 'dropoff_index' => 2]];

        return $payload;
    }

    private function walletJob(int $userId, ?array $payload = null): CourierOrder
    {
        return app(CourierOrderService::class)->create(array_merge(
            $payload ?? $this->jobPayload(),
            ['user_id' => $userId, 'payment_method' => 'wallet']
        ));
    }

    /** Claim, then fail the pickup: the whole job fails. */
    private function failAtPickup(CourierOrder $order, $driver): CourierOrder
    {
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        app(CourierStopService::class)->fail($driver, $claimed->stops[0]->id, 'sender_unavailable');

        return CourierOrder::find($order->id);
    }

    private function driverWallet($driver): float
    {
        return (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance');
    }

    public function test_a_prepaid_job_that_fails_at_pickup_is_refunded_in_full(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $order = $this->walletJob($customer->id);
        $paid = (float) $order->total_price;
        $this->assertEqualsWithDelta(1000 - $paid, $this->walletBalance($customer->id), 0.001);

        $failed = $this->failAtPickup($order, $driver);

        $this->assertSame('failed', $failed->status);
        $this->assertEquals(1000, $this->walletBalance($customer->id), 'every penny back');
        $this->assertFalse((bool) $failed->is_paid);
        $refund = UserWalletHistory::query()->where('remarks', 'courier_order_refund')->sole();
        $this->assertTrue((bool) $refund->is_credit);
        $this->assertEqualsWithDelta($paid, (float) $refund->amount, 0.001);
        $this->assertSame($order->id, $refund->transaction_id);
    }

    public function test_a_job_that_fails_after_the_parcel_was_collected_is_refunded_too(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $claimed = app(CourierPoolService::class)->claim($driver, $this->walletJob($customer->id)->id);
        $stops = app(CourierStopService::class);
        [$pickup, $drop] = $claimed->stops;
        $stops->arrive($driver, $pickup->id);
        $stops->complete($driver, $pickup->id);
        $stops->arrive($driver, $drop->id);

        $stops->fail($driver, $drop->id, 'recipient_refused');

        $this->assertSame('failed', CourierOrder::find($claimed->id)->status);
        $this->assertEquals(1000, $this->walletBalance($customer->id));
    }

    public function test_a_driver_who_never_arrived_earns_nothing_and_owes_nothing_on_a_failed_job(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();

        $failed = $this->failAtPickup($this->walletJob($customer->id), $driver);

        // This driver never arrived at the stop (failed it straight from the offer), so no call-out
        // fee is due either; see CourierCalloutFeeTest for the driver who did turn up.
        $this->assertEquals(0, $this->driverWallet($driver));
        $this->assertSame(0, DriverCashLedger::count());
        $this->assertSame(0.0, (float) $failed->callout_fee);
    }

    public function test_a_job_where_something_was_delivered_is_not_refunded(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $claimed = app(CourierPoolService::class)->claim($driver, $this->walletJob($customer->id, $this->twoDropoffPayload())->id);
        $stops = app(CourierStopService::class);
        [$pickup, $d1, $d2] = $claimed->stops;
        $stops->arrive($driver, $pickup->id);
        $stops->complete($driver, $pickup->id);
        $stops->arrive($driver, $d1->id);
        $stops->complete($driver, $d1->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);

        $stops->fail($driver, $d2->id, 'recipient_unavailable'); // one parcel did arrive

        $order = CourierOrder::find($claimed->id);
        $this->assertSame('completed', $order->status);
        $this->assertTrue((bool) $order->is_paid, 'kept: the service was delivered');
        $this->assertLessThan(1000, $this->walletBalance($customer->id));
        $this->assertSame(0, UserWalletHistory::where('remarks', 'courier_order_refund')->count());
        $this->assertGreaterThan(0, $this->driverWallet($driver), 'and the driver is paid');
    }

    public function test_a_failed_cash_job_has_nothing_to_refund(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $order = $this->createJob(['user_id' => $customer->id, 'payment_method' => 'cash']);

        $failed = $this->failAtPickup($order, $driver);

        $this->assertSame('failed', $failed->status);
        $this->assertEquals(1000, $this->walletBalance($customer->id), 'the wallet is untouched');
        $this->assertSame(0, UserWalletHistory::count());
        $this->assertSame(0, DriverCashLedger::count(), 'no cash was ever collected');
    }

    public function test_the_refund_can_only_happen_once(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $failed = $this->failAtPickup($this->walletJob($customer->id), $driver);
        $earnings = app(CourierEarningsService::class);

        $this->assertFalse($earnings->refundFailed($failed), 'already refunded when the job failed');
        CourierOrder::query()->update(['updated_at' => now()->subHour()]);
        $this->assertSame(0, $earnings->refundFailedPending());

        $this->assertEquals(1000, $this->walletBalance($customer->id));
        $this->assertSame(1, UserWalletHistory::where('remarks', 'courier_order_refund')->count());
    }

    public function test_a_refund_error_never_changes_the_outcome_and_the_sweep_recovers_it(): void
    {
        $flaky = new class(app(\Modules\Courier\Services\CourierCodLedgerService::class)) extends CourierPaymentService {
            public bool $fail = true;

            public function refundWallet(CourierOrder $order, float $keep = 0): bool
            {
                if ($this->fail) {
                    throw new \RuntimeException('wallet service down');
                }

                return parent::refundWallet($order);
            }
        };
        $this->app->instance(CourierPaymentService::class, $flaky);
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $order = $this->app->make(CourierOrderService::class)->create(array_merge($this->jobPayload(), ['user_id' => $customer->id, 'payment_method' => 'wallet']));
        $flaky->fail = false;
        $charged = $this->walletBalance($customer->id);
        $flaky->fail = true;

        $failed = $this->failAtPickup($order, $driver);

        $this->assertSame('failed', $failed->status, 'the failure itself is recorded regardless');
        $this->assertTrue((bool) $failed->is_paid, 'refund still owed');
        $this->assertEquals($charged, $this->walletBalance($customer->id));

        $this->assertSame(0, app(CourierEarningsService::class)->refundFailedPending(), 'too fresh to race the request');
        $flaky->fail = false;
        CourierOrder::query()->update(['updated_at' => now()->subMinutes(5)]);
        $this->assertSame(1, app(CourierEarningsService::class)->refundFailedPending());

        $this->assertEquals(1000, $this->walletBalance($customer->id));
        $this->assertFalse((bool) CourierOrder::find($order->id)->is_paid);
    }

    public function test_the_sweep_leaves_other_jobs_alone(): void
    {
        $customer = $this->makeCustomer(1000);
        $active = $this->walletJob($customer->id);          // still pooled, paid
        $done = $this->walletJob($customer->id);
        $done->update(['status' => 'completed']);           // delivered, paid
        CourierOrder::query()->update(['updated_at' => now()->subHour()]);

        $this->assertSame(0, app(CourierEarningsService::class)->refundFailedPending());
        $this->assertTrue((bool) $active->fresh()->is_paid);
        $this->assertTrue((bool) $done->fresh()->is_paid);
    }

    public function test_the_scheduled_command_reports_what_it_refunded(): void
    {
        $this->setting('courier-delivery-addon', '1');
        $customer = $this->makeCustomer(1000);
        $order = $this->walletJob($customer->id);
        // A failure whose refund got lost: failed + still paid.
        $order->update(['status' => 'failed', 'updated_at' => now()->subHour()]);
        CourierOrder::query()->whereKey($order->id)->update(['updated_at' => now()->subHour()]);

        $this->artisan('courier:settle-pending')->expectsOutputToContain('refunded 1 failed job')->assertSuccessful();

        $this->assertEquals(1000, $this->walletBalance($customer->id));
    }

    public function test_the_customer_sees_a_refund_marker_only_once_money_is_back(): void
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
        $driver = $this->makeDriver();

        $id = $this->postJson('/api/v1/courier/orders', array_merge($this->jobPayload(), ['payment_method' => 'wallet', 'client_token' => 't1']))
            ->assertOk()->json('data.id');
        $this->assertFalse($this->getJson("/api/v1/courier/orders/$id")->json('data.refunded'), 'a live paid job is not refunded');

        $claimed = app(CourierPoolService::class)->claim($driver, $id);
        app(CourierStopService::class)->fail($driver, $claimed->stops[0]->id, 'sender_unavailable');

        $detail = $this->getJson("/api/v1/courier/orders/$id")->assertOk()->json('data');
        $this->assertSame('failed', $detail['stage']);
        $this->assertTrue($detail['refunded']);
        $this->assertFalse($detail['is_paid']);
        $listed = collect($this->getJson('/api/v1/courier/orders')->json('data.orders'))->firstWhere('id', $id);
        $this->assertTrue($listed['refunded']);

        // Pending case: failed, but the money has not come back yet.
        CourierOrder::query()->whereKey($id)->update(['is_paid' => true]);
        $this->assertFalse($this->getJson("/api/v1/courier/orders/$id")->json('data.refunded'));
    }

    public function test_a_cancelled_cash_job_is_never_marked_refunded(): void
    {
        $this->setting('courier-delivery-addon', '1');
        $customer = $this->makeCustomer(1000);
        $order = $this->createJob(['user_id' => $customer->id, 'payment_method' => 'cash']);

        app(CourierOrderService::class)->cancel($order);

        $this->assertFalse(\Modules\Courier\Support\CourierCustomerPresenter::refunded($order->fresh()));
    }
}
