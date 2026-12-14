<?php

namespace Tests\Feature\Courier;

use App\Models\Driver\Cod\DriverCashLedger;
use App\Models\Driver\Cod\DriverCodBalance;
use App\Models\Payment\DriverWallet;
use App\Models\Payment\DriverWalletHistory;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierCodLedgerService;
use Modules\Courier\Services\CourierEarningsService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;

class CourierEarningsTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing(); // 20% platform commission
        $this->setting('food_cod_outstanding_limit', '1000');
    }

    /** Claim a job and drive every stop to completion. Returns the settled-or-not order. */
    private function deliver(CourierOrder $order, $driver, int $dropoffsToFail = 0): CourierOrder
    {
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        $stops = app(CourierStopService::class);
        $pickups = $claimed->stops->where('type', 'pickup');
        $drops = $claimed->stops->where('type', 'dropoff')->values();

        foreach ($pickups as $p) {
            $stops->arrive($driver, $p->id);
            $stops->complete($driver, $p->id);
        }
        foreach ($drops as $i => $d) {
            if ($i < $dropoffsToFail) {
                $stops->fail($driver, $d->id, 'recipient_unavailable');
                continue;
            }
            $stops->arrive($driver, $d->id);
            $stops->complete($driver, $d->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);
        }

        return CourierOrder::find($order->id);
    }

    private function driverWalletBalance($driver): float
    {
        return (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance');
    }

    private function owed($driver): float
    {
        return (float) DriverCodBalance::query()->where('driver_id', $driver->id)->value('outstanding_amount');
    }

    public function test_the_real_shared_tables_are_in_play(): void
    {
        $this->assertTrue(app(CourierCodLedgerService::class)->isAvailable());
        $this->assertTrue(\Schema::hasColumn('driver_cash_ledger', 'courier_order_id'));
        $this->assertTrue(\Schema::hasColumn('courier_orders', 'settled_at'));
    }

    public function test_a_wallet_paid_job_pays_the_driver_their_share_and_nothing_is_owed(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $order = $this->deliver($this->createJob(['user_id' => $customer->id, 'payment_method' => 'wallet']), $driver);

        $this->assertNotNull($order->settled_at);
        $this->assertEqualsWithDelta((float) $order->driver_amount, $this->driverWalletBalance($driver), 0.001);
        $this->assertGreaterThan(0, $this->driverWalletBalance($driver));
        $history = DriverWalletHistory::query()->where('user_id', $driver->id)->sole();
        $this->assertSame('courier_delivery_earning', $history->remarks);
        $this->assertTrue((bool) $history->is_credit);
        $this->assertSame($order->id, $history->transaction_id);
        $this->assertSame(0, DriverCashLedger::count(), 'no cash changed hands');
        $this->assertEquals(0, $this->owed($driver));
    }

    public function test_a_cash_paid_job_leaves_the_driver_owing_only_the_platform_share(): void
    {
        $driver = $this->makeDriver();
        $order = $this->deliver($this->createJob(['payment_method' => 'cash']), $driver);

        $total = (float) $order->total_price;
        $driverShare = (float) $order->driver_amount;
        $this->assertEqualsWithDelta($total - $driverShare, $this->owed($driver), 0.01);
        $this->assertGreaterThan(0, $this->owed($driver));

        $types = DriverCashLedger::query()->where('courier_order_id', $order->id)->pluck('entry_type')->sort()->values()->all();
        $this->assertSame(['cod_collected', 'earning_retained', 'remittance_due'], $types);
        $this->assertEqualsWithDelta($total, (float) DriverCashLedger::where('entry_type', 'cod_collected')->value('amount'), 0.01);
        $this->assertEqualsWithDelta($driverShare, (float) DriverCashLedger::where('entry_type', 'earning_retained')->value('amount'), 0.01);
        $this->assertEquals(0, $this->driverWalletBalance($driver), 'cash jobs pay the driver in hand, not via wallet');
        $this->assertNotNull($order->settled_at);
    }

    public function test_goods_cash_is_owed_in_full_on_top_of_a_wallet_paid_fee(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $payload = $this->jobPayload(['user_id' => $customer->id, 'payment_method' => 'wallet']);
        $payload['stops'][1]['cod_amount'] = 250;

        $order = $this->deliver(app(\Modules\Courier\Services\CourierOrderService::class)->create($payload), $driver);

        $this->assertEquals(250, $this->owed($driver), 'the 250 collected from the recipient belongs to the platform/sender');
        $this->assertEqualsWithDelta((float) $order->driver_amount, $this->driverWalletBalance($driver), 0.001, 'fee share still paid via wallet');
    }

    public function test_cash_fee_and_goods_cash_combine(): void
    {
        $driver = $this->makeDriver();
        $payload = $this->jobPayload(['payment_method' => 'cash']);
        $payload['stops'][1]['cod_amount'] = 250;

        $order = $this->deliver(app(\Modules\Courier\Services\CourierOrderService::class)->create($payload), $driver);

        $expected = (float) $order->total_price - (float) $order->driver_amount + 250;
        $this->assertEqualsWithDelta($expected, $this->owed($driver), 0.01);
    }

    public function test_only_goods_cash_from_delivered_stops_counts(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $payload = $this->jobPayload(['user_id' => $customer->id, 'payment_method' => 'wallet']);
        $payload['stops'] = [
            ['type' => 'pickup', 'address' => 'P', 'latitude' => 12.90, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D1', 'latitude' => 12.92, 'longitude' => 77.60, 'cod_amount' => 100],
            ['type' => 'dropoff', 'address' => 'D2', 'latitude' => 12.94, 'longitude' => 77.60, 'cod_amount' => 300],
        ];
        $payload['parcels'] = [['pickup_index' => 0, 'dropoff_index' => 1], ['pickup_index' => 0, 'dropoff_index' => 2]];

        $this->deliver(app(\Modules\Courier\Services\CourierOrderService::class)->create($payload), $driver, dropoffsToFail: 1);

        $this->assertEquals(300, $this->owed($driver), 'D1 (100) failed, so only D2 (300) was actually collected');
    }

    public function test_settling_twice_never_pays_or_charges_twice(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $wallet = $this->deliver($this->createJob(['user_id' => $customer->id, 'payment_method' => 'wallet']), $driver);
        $cash = $this->deliver($this->createJob(['payment_method' => 'cash']), $driver);
        $earnings = app(CourierEarningsService::class);
        $walletBefore = $this->driverWalletBalance($driver);
        $owedBefore = $this->owed($driver);
        $rowsBefore = DriverCashLedger::count();

        $this->assertFalse($earnings->settle($wallet->fresh()));
        $this->assertFalse($earnings->settle($cash->fresh()));
        // Even if settled_at were lost, the per-entry idempotency keys protect the money.
        CourierOrder::query()->update(['settled_at' => null]);
        $earnings->settle($wallet->fresh());
        $earnings->settle($cash->fresh());

        $this->assertEquals($walletBefore, $this->driverWalletBalance($driver));
        $this->assertEquals($owedBefore, $this->owed($driver));
        $this->assertSame($rowsBefore, DriverCashLedger::count());
        $this->assertSame(1, DriverWalletHistory::query()->where('remarks', 'courier_delivery_earning')->count());
    }

    public function test_a_job_where_nothing_was_delivered_pays_nothing(): void
    {
        $driver = $this->makeDriver();
        $order = $this->deliver($this->createJob(['payment_method' => 'cash']), $driver, dropoffsToFail: 1);

        $this->assertSame('failed', $order->status);
        $this->assertSame(0, DriverCashLedger::count());
        $this->assertEquals(0, $this->owed($driver));
        $this->assertEquals(0, $this->driverWalletBalance($driver), 'never arrived, so no call-out fee either');
        $this->assertSame(0.0, (float) $order->callout_fee);
        $this->assertNotNull($order->settled_at, 'the (no-fee) decision is recorded so it is not revisited');
    }

    public function test_a_settlement_error_never_blocks_the_delivery_and_the_sweep_recovers(): void
    {
        $failing = new class extends CourierCodLedgerService {
            public bool $fail = true;

            public function postCompletion(CourierOrder $order, int $driverId, float $goodsCashCollected): ?DriverCashLedger
            {
                if ($this->fail) {
                    throw new \RuntimeException('ledger down');
                }

                return parent::postCompletion($order, $driverId, $goodsCashCollected);
            }
        };
        $this->app->instance(CourierCodLedgerService::class, $failing);
        $driver = $this->makeDriver();

        $order = $this->deliver($this->createJob(['payment_method' => 'cash']), $driver);

        $this->assertSame('completed', $order->status, 'the driver finished the delivery regardless');
        $this->assertNull($order->settled_at);
        $this->assertEquals(0, $this->owed($driver));

        // Too fresh for the sweep (it must not race the request that just finished)...
        $this->assertSame(0, app(CourierEarningsService::class)->settlePending());
        // ...but once it has aged, and the ledger is back, the sweep posts it.
        $failing->fail = false;
        CourierOrder::query()->update(['updated_at' => now()->subMinutes(5)]);
        $this->assertSame(1, app(CourierEarningsService::class)->settlePending());

        $this->assertNotNull($order->fresh()->settled_at);
        $this->assertGreaterThan(0, $this->owed($driver));
    }

    public function test_a_driver_over_the_cash_limit_cannot_take_cash_jobs_but_can_take_prepaid_ones(): void
    {
        $this->setting('food_cod_outstanding_limit', '100');
        $driver = $this->makeDriver();
        DriverCodBalance::query()->create(['driver_id' => $driver->id, 'outstanding_amount' => 150, 'lifetime_collected' => 150, 'lifetime_remitted' => 0, 'cod_blocked_at' => now()]);
        $customer = $this->makeCustomer(1000);
        $pool = app(CourierPoolService::class);

        $cash = $this->createJob(['payment_method' => 'cash']);
        try {
            $pool->claim($driver, $cash->id);
            $this->fail('A blocked driver must not take a cash job');
        } catch (CourierException $e) {
            $this->assertSame('cod_blocked', $e->errorCode);
        }
        $this->assertSame('pooled', $cash->fresh()->status, 'the job stays available to others');

        $goods = $this->jobPayload(['user_id' => $customer->id, 'payment_method' => 'wallet']);
        $goods['stops'][1]['cod_amount'] = 50;
        $withGoods = app(\Modules\Courier\Services\CourierOrderService::class)->create($goods);
        $this->expectExceptionObject(CourierException::codBlocked());
        $pool->claim($driver, $withGoods->id);
    }

    public function test_prepaid_jobs_without_goods_cash_are_still_open_to_a_blocked_driver(): void
    {
        $this->setting('food_cod_outstanding_limit', '100');
        $driver = $this->makeDriver();
        DriverCodBalance::query()->create(['driver_id' => $driver->id, 'outstanding_amount' => 150, 'lifetime_collected' => 150, 'lifetime_remitted' => 0, 'cod_blocked_at' => now()]);
        $customer = $this->makeCustomer(1000);

        $claimed = app(CourierPoolService::class)->claim($driver, $this->createJob(['user_id' => $customer->id, 'payment_method' => 'wallet'])->id);

        $this->assertSame('assigned', $claimed->status);
    }

    public function test_dispatchers_cannot_assign_cash_jobs_to_a_blocked_driver_either(): void
    {
        $this->setting('food_cod_outstanding_limit', '100');
        $driver = $this->makeDriver();
        DriverCodBalance::query()->create(['driver_id' => $driver->id, 'outstanding_amount' => 150, 'lifetime_collected' => 150, 'lifetime_remitted' => 0, 'cod_blocked_at' => now()]);

        $this->expectExceptionObject(CourierException::codBlocked());
        app(CourierPoolService::class)->assign($this->createJob(['payment_method' => 'cash']), $driver);
    }

    public function test_a_late_release_penalty_is_added_to_what_the_driver_owes(): void
    {
        $this->setting('courier_release_penalty_amount', '25');
        $this->setting('courier_release_free_window_minutes', '5');
        $driver = $this->makeDriver();
        $pool = app(CourierPoolService::class);

        $quick = $pool->claim($driver, $this->createJob()->id);
        $pool->release($driver, $quick->id);
        $this->assertEquals(0, $this->owed($driver), 'inside the free window costs nothing');

        $slow = $pool->claim($driver, $this->createJob()->id);
        $slow->update(['claimed_at' => now()->subMinutes(30)]);
        $pool->release($driver, $slow->id);

        $this->assertEquals(25, $this->owed($driver));
        $row = DriverCashLedger::query()->where('entry_type', 'adjustment')->sole();
        $this->assertSame('increase_payable', $row->direction);
        $this->assertSame($slow->id, $row->courier_order_id);
        $this->assertSame('courier_release_penalty', $row->meta['reason']);
    }

    public function test_a_penalty_can_push_a_driver_over_the_limit_and_block_them(): void
    {
        $this->setting('courier_release_penalty_amount', '60');
        $this->setting('courier_release_free_window_minutes', '0');
        $this->setting('food_cod_outstanding_limit', '50');
        $driver = $this->makeDriver();
        $pool = app(CourierPoolService::class);

        $job = $pool->claim($driver, $this->createJob()->id);
        $job->update(['claimed_at' => now()->subMinutes(10)]);
        $pool->release($driver, $job->id);

        $this->assertNotNull(DriverCodBalance::where('driver_id', $driver->id)->value('cod_blocked_at'));
        $this->assertTrue(app(CourierCodLedgerService::class)->status($driver->id)['blocked']);
        $this->assertSame(1, \DB::table('settlement_logs')->where('action', 'cod_blocked')->count());
    }

    public function test_no_penalty_row_when_penalty_is_zero(): void
    {
        $this->setting('courier_release_penalty_amount', '0');
        $driver = $this->makeDriver();
        $pool = app(CourierPoolService::class);
        $job = $pool->claim($driver, $this->createJob()->id);
        $job->update(['claimed_at' => now()->subHour()]);

        $pool->release($driver, $job->id);

        $this->assertSame(0, DriverCashLedger::count());
    }

    public function test_the_admin_job_page_shows_whether_the_payout_has_been_posted(): void
    {
        $this->withoutMiddleware();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $driver = $this->makeDriver();
        $order = $this->deliver($this->createJob(['payment_method' => 'cash']), $driver);
        $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];

        $posted = $this->withHeaders($inertia)->get("/courier/admin/orders/view/{$order->id}")->assertOk();
        $this->assertNotNull($posted->json('props.order.settled_at'));

        CourierOrder::query()->whereKey($order->id)->update(['settled_at' => null]);
        $pending = $this->withHeaders($inertia)->get("/courier/admin/orders/view/{$order->id}")->assertOk();
        $this->assertNull($pending->json('props.order.settled_at'));
    }
}
