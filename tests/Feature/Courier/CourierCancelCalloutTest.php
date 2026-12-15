<?php

namespace Tests\Feature\Courier;

use App\Models\Payment\DriverWallet;
use App\Models\Payment\DriverWalletHistory;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierEarningsService;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierZoneResolver;

/**
 * A dispatcher OR the customer who cancels after the driver has already turned up costs that driver
 * a trip, so the driver is compensated (same call-out fee as a customer-side failure). A system
 * cancellation (expiry, housekeeping) is not covered: the driver was not involved.
 */
class CourierCancelCalloutTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->setting('courier_callout_fee_enabled', '1');
        $this->setting('courier_callout_fee_percent', '50');
    }

    /** A claimed job; the driver has arrived at the pickup if $arrive. */
    private function claimed(array $payload, $driver, bool $arrive = true): CourierOrder
    {
        $order = app(CourierOrderService::class)->create(array_merge($this->jobPayload(), $payload));
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        if ($arrive) {
            $this->arriveAt($driver, $claimed->stops[0]);
        }

        return CourierOrder::find($order->id);
    }

    private function cancel(CourierOrder $order, string $by, ?string $reason = null): CourierOrder
    {
        app(CourierOrderService::class)->cancel($order, $reason, $by);

        return CourierOrder::find($order->id);
    }

    private function driverWallet($driver): float
    {
        return (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance');
    }

    private function feeRows($driver)
    {
        return DriverWalletHistory::query()->where('user_id', $driver->id)->where('remarks', 'courier_callout_fee');
    }

    public function test_a_dispatcher_cancelling_after_the_driver_arrived_pays_the_driver_half_their_share(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed(['payment_method' => 'cash'], $driver);

        $cancelled = $this->cancel($order, 'dispatcher', 'customer phoned to cancel');

        $expected = round((float) $cancelled->driver_amount * 0.5, 2);
        $this->assertSame('cancelled', $cancelled->status);
        $this->assertSame('dispatcher', $cancelled->cancelled_by);
        $this->assertGreaterThan(0, $expected);
        $this->assertEqualsWithDelta($expected, $this->driverWallet($driver), 0.001);
        $this->assertEqualsWithDelta($expected, (float) $cancelled->callout_fee, 0.001);
        $this->assertNotNull($cancelled->settled_at);
        $row = $this->feeRows($driver)->sole();
        $this->assertTrue((bool) $row->is_credit);
        $this->assertSame($order->id, $row->transaction_id);
    }

    public function test_the_customer_is_still_refunded_in_full_and_the_driver_is_paid_as_well(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $order = $this->claimed(['user_id' => $customer->id, 'payment_method' => 'wallet'], $driver);

        $this->cancel($order, 'dispatcher');

        $this->assertEquals(1000, $this->walletBalance($customer->id), 'customer whole');
        $this->assertGreaterThan(0, $this->driverWallet($driver), 'driver compensated by the platform');
    }

    public function test_the_reason_given_does_not_matter(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed(['payment_method' => 'cash'], $driver);

        $cancelled = $this->cancel($order, 'dispatcher', 'i_just_felt_like_it');

        $this->assertGreaterThan(0, (float) $cancelled->callout_fee, 'the cancellation is not the driver\'s doing');
    }

    public function test_cancelling_before_the_driver_arrived_pays_nothing_but_records_the_decision(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed(['payment_method' => 'cash'], $driver, arrive: false);

        $cancelled = $this->cancel($order, 'dispatcher');

        $this->assertEquals(0, $this->driverWallet($driver));
        $this->assertSame(0.0, (float) $cancelled->callout_fee);
        $this->assertNotNull($cancelled->settled_at, 'decided, so the sweep will not revisit it');
    }

    public function test_a_customer_cancelling_after_the_driver_arrived_pays_the_driver_too(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $order = $this->claimed(['user_id' => $customer->id, 'payment_method' => 'wallet'], $driver);

        $cancelled = $this->cancel($order, 'customer', 'changed_mind');

        $expected = round((float) $cancelled->driver_amount * 0.5, 2);
        $this->assertSame('customer', $cancelled->cancelled_by);
        $this->assertGreaterThan(0, $expected);
        $this->assertEqualsWithDelta($expected, $this->driverWallet($driver), 0.001);
        $this->assertEqualsWithDelta($expected, (float) $cancelled->callout_fee, 0.001);
        $this->assertNotNull($cancelled->settled_at);
        $this->assertSame(1, $this->feeRows($driver)->count());
        $this->assertEquals(1000, $this->walletBalance($customer->id), 'the customer is refunded in full: the platform bears the driver\'s fee');
    }

    public function test_a_customer_cancelling_before_the_driver_arrived_pays_nothing(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed(['payment_method' => 'cash'], $driver, arrive: false);

        $cancelled = $this->cancel($order, 'customer');

        $this->assertEquals(0, $this->driverWallet($driver));
        $this->assertSame(0.0, (float) $cancelled->callout_fee);
        $this->assertNotNull($cancelled->settled_at, 'decided, so the sweep will not revisit it');
    }

    public function test_a_customer_cancelling_a_cash_job_after_arrival_pays_the_driver_without_any_cash_moving(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed(['payment_method' => 'cash'], $driver);

        $this->cancel($order, 'customer');

        $this->assertGreaterThan(0, $this->driverWallet($driver));
        $this->assertSame(0, \App\Models\Driver\Cod\DriverCashLedger::count(), 'no cash was ever collected');
    }

    public function test_system_cancellations_still_never_pay(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed(['payment_method' => 'cash'], $driver);

        $cancelled = $this->cancel($order, 'system');

        $this->assertEquals(0, $this->driverWallet($driver));
        $this->assertNull($cancelled->settled_at);
        CourierOrder::query()->update(['updated_at' => now()->subHour()]);
        $this->assertSame(0, app(CourierEarningsService::class)->payCalloutPending(), 'and the sweep ignores them');
    }

    public function test_an_unattributed_cancellation_pays_nothing(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed(['payment_method' => 'cash'], $driver);

        app(CourierOrderService::class)->cancel($order); // no "by": treated as a system action

        $this->assertEquals(0, $this->driverWallet($driver));
        $this->assertSame('system', CourierOrder::find($order->id)->cancelled_by);
    }

    public function test_a_job_nobody_had_claimed_has_no_driver_to_pay(): void
    {
        $order = $this->createJob(['payment_method' => 'cash']);

        $cancelled = $this->cancel($order, 'dispatcher');

        $this->assertSame('cancelled', $cancelled->status);
        $this->assertSame(0, DriverWalletHistory::where('remarks', 'courier_callout_fee')->count());
        $this->assertNull($cancelled->settled_at);
    }

    public function test_the_percentage_the_switch_and_the_cap_apply_here_too(): void
    {
        $driver = $this->makeDriver();

        $this->setting('courier_callout_fee_percent', '100');
        $full = $this->cancel($this->claimed(['payment_method' => 'cash'], $driver), 'dispatcher');
        $this->assertEqualsWithDelta((float) $full->driver_amount, (float) $full->callout_fee, 0.001);

        $this->setting('courier_callout_fee_percent', '500');
        $capped = $this->cancel($this->claimed(['payment_method' => 'cash'], $driver), 'dispatcher');
        $this->assertEqualsWithDelta((float) $capped->driver_amount, (float) $capped->callout_fee, 0.001, 'never more than normal pay');

        $this->setting('courier_callout_fee_enabled', '0');
        $off = $this->cancel($this->claimed(['payment_method' => 'cash'], $driver), 'dispatcher');
        $this->assertSame(0.0, (float) $off->callout_fee);
    }

    public function test_it_cannot_be_paid_twice(): void
    {
        $driver = $this->makeDriver();
        $order = $this->cancel($this->claimed(['payment_method' => 'cash'], $driver), 'dispatcher');
        $balance = $this->driverWallet($driver);
        $earnings = app(CourierEarningsService::class);

        $this->assertSame(0.0, $earnings->payCalloutFee($order->fresh()));
        CourierOrder::query()->whereKey($order->id)->update(['settled_at' => null]); // even if the marker were lost
        $earnings->payCalloutFee($order->fresh());

        $this->assertSame(1, $this->feeRows($driver)->count());
        $this->assertEquals($balance, $this->driverWallet($driver));
        try {
            app(CourierOrderService::class)->cancel($order->fresh(), null, 'dispatcher'); // cancelling again is refused
            $this->fail('A cancelled job cannot be cancelled again');
        } catch (\Modules\Courier\Exceptions\CourierException $e) {
            $this->assertSame('not_cancellable', $e->errorCode);
        }
        $this->assertSame(1, $this->feeRows($driver)->count());
    }

    public function test_a_job_with_a_completed_stop_cannot_be_cancelled_so_pays_nothing_here(): void
    {
        $driver = $this->makeDriver();
        $order = $this->claimed(['payment_method' => 'cash'], $driver);
        $stops = app(CourierStopService::class);
        $stops->complete($driver, $order->stops()->orderBy('sequence')->first()->id);

        try {
            $this->cancel($order, 'dispatcher');
            $this->fail('Should be refused');
        } catch (\Modules\Courier\Exceptions\CourierException $e) {
            $this->assertSame('already_started', $e->errorCode);
        }
        $this->assertSame(0, $this->feeRows($driver)->count());
    }

    public function test_a_payment_error_never_undoes_the_cancellation_and_the_sweep_recovers(): void
    {
        $ledger = app(\Modules\Courier\Services\CourierCodLedgerService::class);
        $earnings = new class($ledger, new \Modules\Courier\Services\CourierPaymentService($ledger), app(\Modules\Courier\Services\CourierCodPayoutService::class)) extends CourierEarningsService {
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
        $order = $this->claimed(['payment_method' => 'cash'], $driver);

        $cancelled = $this->cancel($order, 'dispatcher');

        $this->assertSame('cancelled', $cancelled->status, 'the dispatcher\'s cancellation stands');
        $this->assertNull($cancelled->settled_at);
        $this->assertEquals(0, $this->driverWallet($driver));

        $this->assertSame(0, $earnings->payCalloutPending(), 'too fresh to race the request');
        $earnings->fail = false;
        CourierOrder::query()->update(['updated_at' => now()->subMinutes(5)]);
        $this->assertSame(1, $earnings->payCalloutPending());
        $this->assertGreaterThan(0, $this->driverWallet($driver));
    }

    public function test_both_the_admin_panel_and_dispatcher_pro_endpoints_count_as_a_dispatcher_cancelling(): void
    {
        $this->withoutMiddleware();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';

        foreach (['/courier/admin/orders', '/dispatcher-pro/courier/orders'] as $base) {
            $driver = $this->makeDriver();
            $order = $this->claimed(['payment_method' => 'cash'], $driver);

            $this->postJson("$base/{$order->id}/cancel", ['reason' => 'sender_request'])->assertOk();

            $this->assertSame('dispatcher', $order->fresh()->cancelled_by, $base);
            $this->assertGreaterThan(0, $this->driverWallet($driver), $base);
        }
    }

    public function test_cancelling_through_the_customer_api_after_arrival_pays_the_driver(): void
    {
        $this->setting('courier-delivery-addon', '1');
        $customer = $this->makeCustomer(1000);
        Sanctum::actingAs($customer);
        $driver = $this->makeDriver();
        $order = $this->claimed(['user_id' => $customer->id, 'payment_method' => 'wallet'], $driver);

        $this->postJson("/api/v1/courier/orders/{$order->id}/cancel")->assertOk();

        $this->assertSame('customer', $order->fresh()->cancelled_by);
        $this->assertGreaterThan(0, $this->driverWallet($driver));
        $this->assertEquals(1000, $this->walletBalance($customer->id));
    }

    public function test_cancelling_through_the_customer_api_before_arrival_pays_nothing(): void
    {
        $this->setting('courier-delivery-addon', '1');
        $customer = $this->makeCustomer(1000);
        Sanctum::actingAs($customer);
        $driver = $this->makeDriver();
        $order = $this->claimed(['user_id' => $customer->id, 'payment_method' => 'wallet'], $driver, arrive: false);

        $this->postJson("/api/v1/courier/orders/{$order->id}/cancel")->assertOk();

        $this->assertEquals(0, $this->driverWallet($driver));
        $this->assertEquals(1000, $this->walletBalance($customer->id));
    }

    public function test_the_sweep_recovers_a_missed_customer_cancellation_fee(): void
    {
        $driver = $this->makeDriver();
        $order = $this->cancel($this->claimed(['payment_method' => 'cash'], $driver), 'customer');
        DriverWalletHistory::query()->where('remarks', 'courier_callout_fee')->delete();
        DriverWallet::query()->update(['amount_balance' => 0, 'amount_added' => 0]);
        CourierOrder::query()->whereKey($order->id)->update(['settled_at' => null, 'callout_fee' => 0, 'updated_at' => now()->subHour()]);

        $this->assertSame(1, app(CourierEarningsService::class)->payCalloutPending());
        $this->assertGreaterThan(0, $this->driverWallet($driver));
        $this->assertSame(0, app(CourierEarningsService::class)->payCalloutPending(), 'and only once');
    }

    public function test_the_command_pays_a_missed_cancellation_fee_and_the_admin_page_shows_it(): void
    {
        $this->setting('courier-delivery-addon', '1');
        $driver = $this->makeDriver();
        $order = $this->cancel($this->claimed(['payment_method' => 'cash'], $driver), 'dispatcher');
        // a fee that was never posted
        DriverWalletHistory::query()->where('remarks', 'courier_callout_fee')->delete();
        DriverWallet::query()->update(['amount_balance' => 0, 'amount_added' => 0]);
        CourierOrder::query()->whereKey($order->id)->update(['settled_at' => null, 'callout_fee' => 0, 'updated_at' => now()->subHour()]);

        $this->artisan('courier:settle-pending')->expectsOutputToContain('paid 1 call-out fee')->assertSuccessful();
        $this->assertGreaterThan(0, $this->driverWallet($driver));

        $this->withoutMiddleware();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $page = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'])
            ->get("/courier/admin/orders/view/{$order->id}")->assertOk();
        $this->assertSame('dispatcher', $page->json('props.order.cancelled_by'));
        $this->assertGreaterThan(0, $page->json('props.order.callout_fee'));
    }
}
