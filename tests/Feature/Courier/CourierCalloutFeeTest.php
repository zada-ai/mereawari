<?php

namespace Tests\Feature\Courier;

use App\Models\Driver\Cod\DriverCashLedger;
use App\Models\Payment\DriverWallet;
use App\Models\Payment\DriverWalletHistory;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierEarningsService;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPaymentService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Support\CourierJobPresenter;

/**
 * A driver who turns up to a job that then fails for a customer-side reason is paid a share of
 * their normal fee, by the platform. Guarded against abuse: they must have ARRIVED at the stop
 * that failed, and "other" reasons wait for an admin.
 */
class CourierCalloutFeeTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->setting('courier_callout_fee_enabled', '1');
        $this->setting('courier_callout_fee_percent', '50');
    }

    /** Claim, optionally arrive, then fail the (only) drop-off after collecting the parcel. */
    private function failAtDropoff(array $payload, $driver, string $reason = 'recipient_unavailable', bool $arrive = true): CourierOrder
    {
        $order = app(CourierOrderService::class)->create(array_merge($this->jobPayload(), $payload));
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        $stops = app(CourierStopService::class);
        [$pickup, $drop] = $claimed->stops;
        $this->arriveAt($driver, $pickup);
        $stops->complete($driver, $pickup->id);
        if ($arrive) {
            $this->arriveAt($driver, $drop);
        }
        $stops->fail($driver, $drop->id, $reason);

        return CourierOrder::find($order->id);
    }

    private function failAtPickup(array $payload, $driver, string $reason, bool $arrive = true): CourierOrder
    {
        $order = app(CourierOrderService::class)->create(array_merge($this->jobPayload(), $payload));
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        $stops = app(CourierStopService::class);
        if ($arrive) {
            $this->arriveAt($driver, $claimed->stops[0]);
        }
        $stops->fail($driver, $claimed->stops[0]->id, $reason);

        return CourierOrder::find($order->id);
    }

    private function wallet($driver): float
    {
        return (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance');
    }

    private function feeRows($driver)
    {
        return DriverWalletHistory::query()->where('user_id', $driver->id)->where('remarks', 'courier_callout_fee');
    }

    public function test_arriving_and_failing_for_a_customer_reason_pays_half_the_normal_share(): void
    {
        $driver = $this->makeDriver();
        $order = $this->failAtDropoff(['payment_method' => 'cash'], $driver);

        $expected = round((float) $order->driver_amount * 0.5, 2);
        $this->assertSame('failed', $order->status);
        $this->assertGreaterThan(0, $expected);
        $this->assertEqualsWithDelta($expected, $this->wallet($driver), 0.001);
        $this->assertEqualsWithDelta($expected, (float) $order->callout_fee, 0.001);
        $this->assertNotNull($order->settled_at);
        $row = $this->feeRows($driver)->sole();
        $this->assertTrue((bool) $row->is_credit);
        $this->assertSame($order->id, $row->transaction_id);
    }

    public function test_the_customer_is_refunded_in_full_and_the_driver_is_still_paid(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();

        $order = $this->failAtDropoff(['user_id' => $customer->id, 'payment_method' => 'wallet'], $driver);

        $this->assertEquals(1000, $this->walletBalance($customer->id), 'customer whole');
        $this->assertGreaterThan(0, $this->wallet($driver), 'driver compensated by the platform');
        $this->assertEqualsWithDelta((float) $order->driver_amount * 0.5, $this->wallet($driver), 0.01);
    }

    public function test_a_failed_cash_job_pays_the_fee_without_touching_cash_or_the_customer_wallet(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();

        $this->failAtDropoff(['user_id' => $customer->id, 'payment_method' => 'cash'], $driver);

        $this->assertGreaterThan(0, $this->wallet($driver));
        $this->assertEquals(1000, $this->walletBalance($customer->id));
        $this->assertSame(0, DriverCashLedger::count(), 'no cash moved');
    }

    public function test_pickup_failures_count_too(): void
    {
        $driver = $this->makeDriver();

        $order = $this->failAtPickup(['payment_method' => 'cash'], $driver, 'sender_unavailable');

        $this->assertEqualsWithDelta((float) $order->driver_amount * 0.5, $this->wallet($driver), 0.01);
    }

    public function test_failing_without_having_arrived_pays_nothing_but_records_the_decision(): void
    {
        $driver = $this->makeDriver();

        $order = $this->failAtDropoff(['payment_method' => 'cash'], $driver, arrive: false);

        $this->assertSame('failed', $order->status);
        $this->assertEquals(0, $this->wallet($driver), 'a tap on "fail" from the sofa earns nothing');
        $this->assertSame(0.0, (float) $order->callout_fee);
        $this->assertNotNull($order->settled_at, 'decided, so the sweep will not revisit it');
    }

    /** @dataProvider reasonProvider */
    public function test_which_reasons_are_compensated(string $reason, bool $paid): void
    {
        $driver = $this->makeDriver();
        $this->addDriverReason('i_just_felt_like_it'); // an admin-added reason carries no fee

        $this->failAtDropoff(['payment_method' => 'cash'], $driver, $reason);

        $paid ? $this->assertGreaterThan(0, $this->wallet($driver)) : $this->assertEquals(0, $this->wallet($driver));
    }

    public static function reasonProvider(): array
    {
        return [
            'sender unavailable' => ['sender_unavailable', true],
            'wrong address' => ['wrong_address', true],
            'recipient unavailable' => ['recipient_unavailable', true],
            'recipient refused' => ['recipient_refused', true],
            'other (needs review)' => ['other', false],
            'something unknown' => ['i_just_felt_like_it', false],
        ];
    }

    public function test_two_failed_stops_still_mean_one_fee(): void
    {
        $driver = $this->makeDriver();
        $payload = $this->jobPayload(['payment_method' => 'cash']);
        $payload['stops'] = [
            ['type' => 'pickup', 'address' => 'P', 'latitude' => 12.90, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D1', 'latitude' => 12.92, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D2', 'latitude' => 12.94, 'longitude' => 77.60],
        ];
        $payload['parcels'] = [['pickup_index' => 0, 'dropoff_index' => 1], ['pickup_index' => 0, 'dropoff_index' => 2]];
        $claimed = app(CourierPoolService::class)->claim($driver, app(CourierOrderService::class)->create($payload)->id);
        $stops = app(CourierStopService::class);
        [$p, $d1, $d2] = $claimed->stops;
        $this->arriveAt($driver, $p);
        $stops->complete($driver, $p->id);
        foreach ([$d1, $d2] as $d) {
            $this->arriveAt($driver, $d);
            $stops->fail($driver, $d->id, 'recipient_unavailable');
        }

        $order = CourierOrder::find($claimed->id);
        $this->assertSame('failed', $order->status);
        $this->assertSame(1, $this->feeRows($driver)->count());
        $this->assertEqualsWithDelta((float) $order->driver_amount * 0.5, $this->wallet($driver), 0.01, 'not per stop');
    }

    public function test_a_job_that_delivered_something_pays_no_call_out_fee(): void
    {
        $driver = $this->makeDriver();
        $payload = $this->jobPayload(['payment_method' => 'cash']);
        $payload['stops'] = [
            ['type' => 'pickup', 'address' => 'P', 'latitude' => 12.90, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D1', 'latitude' => 12.92, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D2', 'latitude' => 12.94, 'longitude' => 77.60],
        ];
        $payload['parcels'] = [['pickup_index' => 0, 'dropoff_index' => 1], ['pickup_index' => 0, 'dropoff_index' => 2]];
        $claimed = app(CourierPoolService::class)->claim($driver, app(CourierOrderService::class)->create($payload)->id);
        $stops = app(CourierStopService::class);
        [$p, $d1, $d2] = $claimed->stops;
        $this->arriveAt($driver, $p);
        $stops->complete($driver, $p->id);
        $this->arriveAt($driver, $d1);
        $stops->complete($driver, $d1->id, [['type' => 'photo', 'file_path' => 'x.jpg']]);
        $this->arriveAt($driver, $d2);
        $stops->fail($driver, $d2->id, 'recipient_unavailable');

        $this->assertSame('completed', CourierOrder::find($claimed->id)->status);
        $this->assertSame(0, $this->feeRows($driver)->count(), 'they were paid their normal share instead');
    }

    public function test_a_cancelled_job_pays_no_call_out_fee(): void
    {
        $driver = $this->makeDriver();
        $claimed = app(CourierPoolService::class)->claim($driver, $this->createJob()->id);
        $this->arriveAt($driver, $claimed->stops[0]);

        app(CourierOrderService::class)->cancel($claimed);

        $this->assertSame(0, $this->feeRows($driver)->count());
    }

    public function test_the_percentage_and_the_on_off_switch_are_respected(): void
    {
        $driver = $this->makeDriver();

        $this->setting('courier_callout_fee_percent', '100');
        $full = $this->failAtDropoff(['payment_method' => 'cash'], $driver);
        $this->assertEqualsWithDelta((float) $full->driver_amount, (float) $full->callout_fee, 0.001);

        $this->setting('courier_callout_fee_percent', '0');
        $none = $this->failAtDropoff(['payment_method' => 'cash'], $driver);
        $this->assertSame(0.0, (float) $none->callout_fee);

        $this->setting('courier_callout_fee_percent', '50');
        $this->setting('courier_callout_fee_enabled', '0');
        $off = $this->failAtDropoff(['payment_method' => 'cash'], $driver);
        $this->assertSame(0.0, (float) $off->callout_fee);
        $this->assertNotNull($off->settled_at);
    }

    public function test_the_fee_can_never_exceed_the_drivers_normal_pay(): void
    {
        $this->setting('courier_callout_fee_percent', '500'); // a bad value must not become a bonus
        $driver = $this->makeDriver();

        $order = $this->failAtDropoff(['payment_method' => 'cash'], $driver);

        $this->assertEqualsWithDelta((float) $order->driver_amount, (float) $order->callout_fee, 0.001);
    }

    public function test_it_can_only_be_paid_once(): void
    {
        $driver = $this->makeDriver();
        $order = $this->failAtDropoff(['payment_method' => 'cash'], $driver);
        $balance = $this->wallet($driver);
        $earnings = app(CourierEarningsService::class);

        $this->assertSame(0.0, $earnings->payCalloutFee($order->fresh()));
        CourierOrder::query()->whereKey($order->id)->update(['settled_at' => null]); // even if the marker were lost
        $earnings->payCalloutFee($order->fresh());

        $this->assertSame(1, $this->feeRows($driver)->count(), 'the wallet history guards the money independently');
        $this->assertEquals($balance, $this->wallet($driver));
    }

    public function test_a_failure_to_pay_never_changes_the_outcome_and_the_sweep_recovers(): void
    {
        $ledger = app(\Modules\Courier\Services\CourierCodLedgerService::class);
        $earnings = new class($ledger, new CourierPaymentService($ledger), app(\Modules\Courier\Services\CourierCodPayoutService::class)) extends CourierEarningsService {
            public bool $fail = true;

            public function payCalloutFee(CourierOrder $order): float
            {
                if ($this->fail) {
                    throw new \RuntimeException('wallet down');
                }

                return parent::payCalloutFee($order);
            }
        };
        $this->app->instance(CourierEarningsService::class, $earnings);
        $driver = $this->makeDriver();

        $order = $this->failAtDropoff(['payment_method' => 'cash'], $driver);

        $this->assertSame('failed', $order->status, 'the job still ends as failed');
        $this->assertNull($order->settled_at);
        $this->assertEquals(0, $this->wallet($driver));

        $this->assertSame(0, $earnings->payCalloutPending(), 'too fresh to race the request');
        $earnings->fail = false;
        CourierOrder::query()->update(['updated_at' => now()->subMinutes(5)]);
        $this->assertSame(1, $earnings->payCalloutPending());
        $this->assertGreaterThan(0, $this->wallet($driver));
    }

    public function test_a_refund_error_does_not_stop_the_driver_being_paid(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $broken = new class(app(\Modules\Courier\Services\CourierCodLedgerService::class)) extends CourierPaymentService {
            public function refundWallet(CourierOrder $order, float $keep = 0): bool
            {
                throw new \RuntimeException('refund service down');
            }
        };
        $this->app->instance(CourierPaymentService::class, $broken);

        $order = $this->failAtDropoff(['user_id' => $customer->id, 'payment_method' => 'wallet'], $driver);

        $this->assertGreaterThan(0, $this->wallet($driver), 'independent pieces of money');
        $this->assertTrue((bool) $order->is_paid, 'the refund is still owed and will be retried');
    }

    public function test_the_command_pays_and_reports_missed_fees(): void
    {
        $this->setting('courier-delivery-addon', '1');
        $driver = $this->makeDriver();
        $order = $this->failAtDropoff(['payment_method' => 'cash'], $driver);
        // Simulate a fee that was never posted.
        DriverWalletHistory::query()->where('remarks', 'courier_callout_fee')->delete();
        DriverWallet::query()->update(['amount_balance' => 0, 'amount_added' => 0]);
        CourierOrder::query()->whereKey($order->id)->update(['settled_at' => null, 'callout_fee' => 0, 'updated_at' => now()->subHour()]);

        $this->artisan('courier:settle-pending')->expectsOutputToContain('paid 1 call-out fee')->assertSuccessful();

        $this->assertGreaterThan(0, $this->wallet($driver));
    }

    public function test_the_driver_and_admin_can_see_what_was_paid(): void
    {
        $driver = $this->makeDriver();
        $order = $this->failAtDropoff(['payment_method' => 'cash'], $driver);

        $driverView = CourierJobPresenter::detail($order->fresh());
        $this->assertEqualsWithDelta((float) $order->driver_amount * 0.5, $driverView['callout_fee'], 0.01);

        $this->withoutMiddleware();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $adminView = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->get("/courier/admin/orders/view/{$order->id}")->assertOk();
        $this->assertEqualsWithDelta($driverView['callout_fee'], $adminView->json('props.order.callout_fee'), 0.001);
    }
}
