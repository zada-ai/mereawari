<?php

namespace Tests\Feature\Courier;

use App\Models\Driver\Cod\DriverCodBalance;
use App\Models\Payment\DriverWallet;
use App\Models\Payment\UserWalletHistory;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierParcel;
use Modules\Courier\Services\CourierFailureReviewService;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierReturnService;
use Modules\Courier\Services\CourierStopService;

class CourierReturnTest extends CourierTestCase
{
    use MakesReturnJobs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setting('courier_return_enabled', '1');
        $this->setting('courier_return_fee_percent', '50');
        $this->setting('food_cod_outstanding_limit', '1000');
        $this->seedPricing(); // 20% platform commission
    }

    // ---- when a return job is made ----------------------------------------------------------

    public function test_a_parcel_refused_at_the_door_comes_back_as_a_return_job_with_the_same_driver(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'wallet']), $driver);

        $job = $this->returnJob($parent);

        $this->assertNotNull($job);
        $this->assertSame('failed', $parent->status);
        $this->assertSame('assigned', $job->status);
        $this->assertSame('assigned', $job->dispatch_mode);
        $this->assertSame($driver->id, (int) $job->claimed_by_driver_id);
        $this->assertSame($customer->id, (int) $job->user_id);
        $this->assertSame($parent->id, $job->return_of_order_id);
        $this->assertTrue($job->isReturnJob());
        $this->assertEquals(['otp' => true, 'photo' => true, 'signature' => false], $job->pod_requirements);

        [$pickup, $dropoff] = [$job->stops[0], $job->stops[1]];
        $this->assertSame(['pickup', 'completed', 'B'], [$pickup->type, $pickup->status, $pickup->address], 'the failed drop-off address, already done');
        $this->assertSame(['dropoff', 'pending', 'A'], [$dropoff->type, $dropoff->status, $dropoff->address], 'back to the original pickup');
        $this->assertSame(4, strlen($dropoff->otp), 'the sender hands over against a code');
        $this->assertSame(['picked_up'], $job->parcels->pluck('status')->unique()->all());
        $this->assertSame($parent->parcels->first()->id, $job->parcels->first()->return_of_parcel_id);

        $this->assertCount(0, app(CourierPoolService::class)->poolFor($this->makeDriver(), 12.9, 77.6), 'never offered to anyone else');
    }

    public function test_only_customer_side_reasons_after_pickup_make_a_return(): void
    {
        $driver = $this->makeDriver();
        $this->addDriverReason('vehicle_breakdown'); // an admin-added reason: never a return
        foreach (['recipient_refused', 'wrong_address'] as $reason) {
            $this->assertNotNull($this->returnJob($this->attempt($this->oneDrop(), $driver, [$reason])), $reason);
        }
        foreach (['other', 'vehicle_breakdown'] as $reason) {
            $this->assertNull($this->returnJob($this->attempt($this->oneDrop(), $driver, [$reason])), "$reason is left to a human");
        }

        // A pickup that failed never had the parcel in hand.
        $claimed = app(CourierPoolService::class)->claim($driver, $this->oneDrop()->id);
        app(CourierStopService::class)->fail($driver, $claimed->stops[0]->id, 'sender_unavailable');
        $this->assertNull($this->returnJob($claimed));

        // Delivered means nothing to return.
        $this->assertNull($this->returnJob($this->attempt($this->oneDrop(), $driver, [null])));
    }

    public function test_marketplace_platform_funded_and_switched_off_jobs_never_get_one(): void
    {
        $driver = $this->makeDriver();

        $marketplace = $this->attempt($this->oneDrop(['source_type' => 'ecommerce', 'source_id' => 'sub-1', 'payment_method' => 'platform_funded']), $driver);
        $this->assertNull($this->returnJob($marketplace));

        $funded = $this->attempt($this->oneDrop(['payment_method' => 'platform_funded']), $driver);
        $this->assertNull($this->returnJob($funded));

        $this->setting('courier_return_enabled', '0');
        $this->assertNull($this->returnJob($this->attempt($this->oneDrop(), $driver)));
    }

    public function test_it_is_made_once_and_the_sweep_fills_in_a_missed_one(): void
    {
        $driver = $this->makeDriver();
        $this->setting('courier_return_enabled', '0');
        $parent = $this->attempt($this->oneDrop(), $driver);
        $this->assertNull($this->returnJob($parent));

        $this->setting('courier_return_enabled', '1');
        $this->assertSame(1, app(CourierReturnService::class)->createPending());
        $this->assertSame(0, app(CourierReturnService::class)->createPending(), 'the sweep does not make a second');
        $this->assertNull(app(CourierReturnService::class)->createFor($parent), 'nor does a direct call');
        $this->assertSame(1, CourierOrder::query()->where('return_of_order_id', $parent->id)->count());
    }

    // ---- the fee ----------------------------------------------------------------------------

    public function test_the_fee_is_half_the_fare_without_tax_and_the_driver_gets_it_less_the_usual_commission(): void
    {
        $this->setting('courier_service_tax_percent', '10');
        $customer = $this->makeCustomer(1000);
        $parent = $this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'wallet']), $this->makeDriver());
        $job = $this->returnJob($parent);

        $fare = (float) $parent->total_price - (float) $parent->service_tax;
        $this->assertEqualsWithDelta($fare * 0.5, (float) $job->total_price, 0.01, 'half the fare, not counting tax');
        $this->assertEqualsWithDelta((float) $job->total_price * 0.8, (float) $job->driver_amount, 0.01, 'minus the 20% commission');
        $this->assertEqualsWithDelta((float) $job->total_price * 0.2, (float) $job->platform_amount, 0.01);
        $this->assertSame(0.0, (float) $job->service_tax);
    }

    public function test_a_wallet_customer_is_charged_the_fee_on_top_of_their_refund(): void
    {
        $customer = $this->makeCustomer(1000);
        $parent = $this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'wallet']), $this->makeDriver());
        $job = $this->returnJob($parent);

        $this->assertSame('wallet', $job->payment_method);
        $this->assertSame('paid', $job->return_fee_status);
        $this->assertTrue($job->is_paid);
        $this->assertEqualsWithDelta(1000 - (float) $job->total_price, $this->walletBalance($customer->id), 0.01, 'the whole fare came back, and the return fee went out');
        $this->assertTrue(UserWalletHistory::query()->where('user_id', $customer->id)->where('remarks', 'courier_order_payment')->where('transaction_id', $job->id)->exists());
    }

    public function test_the_fee_is_scaled_by_the_share_of_parcels_that_come_back(): void
    {
        $customer = $this->makeCustomer(1000);
        $parent = $this->attempt($this->twoDrops(['order' => ['user_id' => $customer->id, 'payment_method' => 'wallet']]), $this->makeDriver(), ['recipient_unavailable', null]);
        $job = $this->returnJob($parent);

        $this->assertSame('completed', $parent->status, 'one parcel was delivered');
        $this->assertSame(1, $job->parcels->count());
        $this->assertEqualsWithDelta((float) $parent->total_price * 0.5 * 0.5, (float) $job->total_price, 0.01, 'half the fare for half the parcels');
        $this->assertSame('Vase', $job->parcels->first()->description);
    }

    public function test_two_failed_drops_make_one_return_job_with_a_stop_for_each(): void
    {
        $parent = $this->attempt($this->twoDrops(), $this->makeDriver(), ['recipient_unavailable', 'recipient_refused']);
        $job = $this->returnJob($parent);

        $this->assertSame(1, CourierOrder::query()->where('return_of_order_id', $parent->id)->count());
        $this->assertSame(['pickup', 'pickup', 'dropoff'], $job->stops->pluck('type')->all(), 'one done pickup per failed drop-off, one hand-back to the sender');
        $this->assertSame(['Drop A', 'Drop B', 'Sender St'], $job->stops->pluck('address')->all());
        $this->assertSame(2, $job->parcels->count());
        $this->assertSame([$job->stops[2]->id], $job->parcels->pluck('dropoff_stop_id')->unique()->all());
        $this->assertEqualsWithDelta((float) $parent->total_price * 0.5, (float) $job->total_price, 0.01, 'all parcels back: the full 50%');
    }

    public function test_minimum_fee_and_a_zero_percent_fee(): void
    {
        $customer = $this->makeCustomer(1000);
        $this->setting('courier_return_fee_min', '500');
        $job = $this->returnJob($this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'wallet']), $this->makeDriver()));
        $this->assertEquals(500, $job->total_price);

        $this->setting('courier_return_fee_min', '0');
        $this->setting('courier_return_fee_percent', '0');
        $free = $this->returnJob($this->attempt($this->oneDrop(), $this->makeDriver()));
        $this->assertEquals(0, $free->total_price);
        $this->assertSame('waived', $free->return_fee_status);
        $this->assertSame('assigned', $free->status, 'the parcel still goes home');
    }

    // ---- paying for it ----------------------------------------------------------------------

    public function test_a_cash_job_pays_the_return_in_cash_to_the_driver_at_the_handover(): void
    {
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(['payment_method' => 'cash']), $driver);
        $job = $this->returnJob($parent);

        $this->assertSame('cash', $job->payment_method);
        $this->assertSame('cash', $job->return_fee_status);
        $this->assertFalse($job->is_paid);

        $claimed = $job->load('stops');
        $stops = app(CourierStopService::class);
        $home = $claimed->stops->firstWhere('type', 'dropoff');
        $this->arriveAt($driver, $home);
        $stops->complete($driver, $home->id, [['type' => 'photo', 'file_path' => 'h.jpg'], ['type' => 'otp', 'value' => $home->otp]]);

        $done = CourierOrder::find($job->id);
        $this->assertSame('completed', $done->status);
        // The driver collected the fee, kept their share, and owes the platform the rest.
        $this->assertEqualsWithDelta((float) $done->total_price - (float) $done->driver_amount, (float) DriverCodBalance::query()->where('driver_id', $driver->id)->value('outstanding_amount'), 0.01);
    }

    public function test_a_wallet_that_cannot_cover_the_fee_still_sends_the_parcel_home_and_the_fee_stays_owed(): void
    {
        $this->setting('courier_return_fee_percent', '400'); // more than the refund brings back
        $customer = $this->makeCustomer(100); // covers the fare, and gets it back, but never 4x of it
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'wallet']), $driver);
        $job = $this->returnJob($parent);

        $this->assertSame('assigned', $job->status);
        $this->assertSame('platform_funded', $job->payment_method, 'the platform pays the driver');
        $this->assertSame('unpaid', $job->return_fee_status);
        $this->assertGreaterThan(0, (float) $job->return_fee_due);
        $this->assertFalse($job->is_paid);

        $service = app(CourierReturnService::class);
        $this->assertFalse($service->collectDueFee($job), 'nothing to collect from an empty wallet');

        \App\Models\Payment\UserWallet::query()->where('user_id', $customer->id)->update(['amount_balance' => 1000]);
        $due = (float) $job->return_fee_due;
        $this->assertTrue($service->collectDueFee($job));
        $this->assertFalse($service->collectDueFee($job), 'only once');
        $fresh = $job->fresh();
        $this->assertSame('paid', $fresh->return_fee_status);
        $this->assertEquals(0, $fresh->return_fee_due);
        $this->assertEqualsWithDelta(1000 - $due, $this->walletBalance($customer->id), 0.01);
        $this->assertTrue(UserWalletHistory::query()->where('remarks', 'courier_return_fee')->where('amount', $due)->exists());
    }

    // ---- finishing --------------------------------------------------------------------------

    public function test_handing_the_parcel_back_marks_the_original_parcels_returned_and_pays_the_driver(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'wallet']), $driver);
        $job = $this->returnJob($parent);
        $home = $job->stops->firstWhere('type', 'dropoff');

        // A wrong code is refused; the right one finishes it.
        $this->arriveAt($driver, $home);
        try {
            app(CourierStopService::class)->complete($driver, $home->id, [['type' => 'photo', 'file_path' => 'h.jpg'], ['type' => 'otp', 'value' => '0000']]);
            $this->fail('the wrong code should be refused');
        } catch (CourierException $e) {
            $this->assertSame('invalid_otp', $e->errorCode);
        }
        app(CourierStopService::class)->complete($driver, $home->id, [['type' => 'photo', 'file_path' => 'h.jpg'], ['type' => 'otp', 'value' => $home->otp]]);

        $this->assertSame('completed', CourierOrder::find($job->id)->status);
        $this->assertSame(['returned'], CourierParcel::query()->where('courier_order_id', $parent->id)->pluck('status')->unique()->all());
        // The driver was also paid the call-out fee for the failed delivery attempt, as before.
        $this->assertGreaterThan(0, (float) $parent->fresh()->callout_fee);
        $this->assertEqualsWithDelta((float) $job->driver_amount + (float) $parent->fresh()->callout_fee, $this->driverWallet($driver), 0.01, 'the return fee, less commission, reaches the driver');
        $this->assertNull($this->returnJob($job), 'a return job never spawns another');
    }

    public function test_a_return_job_cannot_be_released_or_cancelled(): void
    {
        $driver = $this->makeDriver();
        $job = $this->returnJob($this->attempt($this->oneDrop(), $driver));

        try {
            app(CourierPoolService::class)->release($driver, $job->id);
            $this->fail('release should be refused');
        } catch (CourierException $e) {
            $this->assertSame('return_job', $e->errorCode);
        }

        $this->expectException(CourierException::class);
        app(CourierOrderService::class)->cancel($job, null, 'customer');
    }

    public function test_a_sender_who_cannot_be_reached_sends_the_return_to_admin_review_and_refunds_the_fee(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'wallet']), $driver);
        $job = $this->returnJob($parent);
        $home = $job->stops->firstWhere('type', 'dropoff');

        $this->arriveAt($driver, $home);
        app(CourierStopService::class)->fail($driver, $home->id, 'other');

        $this->assertSame('failed', CourierOrder::find($job->id)->status);
        $this->assertSame(['failed'], CourierParcel::query()->where('courier_order_id', $parent->id)->pluck('status')->unique()->all(), 'still not home');
        $this->assertEqualsWithDelta(1000, $this->walletBalance($customer->id), 0.01, 'no return, no return fee');
        $this->assertTrue(app(CourierFailureReviewService::class)->query()->whereKey($job->id)->exists(), 'an admin decides what happens to the parcel');
        $this->assertSame(1, CourierOrder::query()->where('return_of_order_id', $parent->id)->count());
    }

    public function test_the_original_jobs_own_refunds_still_happen(): void
    {
        $customer = $this->makeCustomer(1000);
        $parent = $this->attempt($this->twoDrops(['order' => ['user_id' => $customer->id, 'payment_method' => 'wallet']]), $this->makeDriver(), ['recipient_unavailable', null]);
        $job = $this->returnJob($parent);

        $this->assertSame('paid', $parent->fresh()->partial_refund_status);
        $this->assertEqualsWithDelta(
            1000 - (float) $parent->total_price + (float) $parent->fresh()->partial_refund_amount - (float) $job->total_price,
            $this->walletBalance($customer->id),
            0.01,
            'paid the trip, got the undelivered parcel\'s add-ons back, paid the return fee'
        );
    }

    public function test_the_sweep_command_reports_returns(): void
    {
        $this->setting('courier_return_enabled', '0');
        $this->attempt($this->oneDrop(), $this->makeDriver());
        $this->setting('courier_return_enabled', '1');

        $this->artisan('courier:settle-pending')->expectsOutputToContain('Made 1 return job(s)')->assertSuccessful();
    }
}
