<?php

namespace Tests\Feature\Courier;

use App\Models\Payment\UserWallet;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierFailureReviewService;
use Modules\Courier\Services\CourierReturnService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierZoneResolver;

class CourierReturnAdminTest extends CourierTestCase
{
    use MakesReturnJobs;

    private array $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];

    protected function setUp(): void
    {
        parent::setUp();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $this->setting('courier-delivery-addon', '1');
        $this->setting('courier_return_enabled', '1');
        $this->setting('courier_return_fee_percent', '50');
        $this->setting('food_cod_outstanding_limit', '1000');
        $this->seedPricing();
        $this->withoutMiddleware(\App\Http\Middleware\HandleInertiaRequests::class);
        $this->app->bind(\Modules\Courier\Http\Controllers\Web\CourierTrackingController::class, fn ($app) => new class($app->make(\Modules\Courier\Services\CourierTrackingService::class)) extends \Modules\Courier\Http\Controllers\Web\CourierTrackingController {
            protected function shell(\Illuminate\Http\Request $request): array
            {
                return ['selectedLocale' => 'en'];
            }
        });
    }

    private function home(CourierOrder $job)
    {
        return $job->load('stops')->stops->firstWhere('type', 'dropoff');
    }

    private function handBack(CourierOrder $job, $driver): void
    {
        $home = $this->home($job);
        $this->arriveAt($driver, $home);
        app(CourierStopService::class)->complete($driver, $home->id, [['type' => 'photo', 'file_path' => 'h.jpg'], ['type' => 'otp', 'value' => $home->otp]]);
    }

    private function admin(string $path, string $method = 'post')
    {
        $this->withoutMiddleware();

        return $this->{$method.'Json'}($path);
    }

    // ---- the customer's view ----------------------------------------------------------------

    public function test_the_customer_sees_what_happened_to_the_parcel_and_what_it_costs(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'wallet']), $driver);
        $job = $this->returnJob($parent);
        Sanctum::actingAs($customer);

        $detail = $this->getJson("/api/v1/courier/orders/{$parent->id}")->assertOk()->json('data');
        $this->assertFalse($detail['is_return']);
        $this->assertSame($job->order_no, $detail['return_job']['order_no']);
        $this->assertSame('returning', $detail['return_job']['state']);
        $this->assertEquals($job->total_price, $detail['return_job']['fee']);
        $this->assertSame('paid', $detail['return_job']['fee_status']);
        $this->assertSame([$this->home($job)->otp], $detail['return_job']['codes'], 'the code the sender gives the driver');
        $this->assertNull($detail['return_fee']);

        $ret = $this->getJson("/api/v1/courier/orders/{$job->id}")->assertOk()->json('data');
        $this->assertTrue($ret['is_return']);
        $this->assertSame($parent->order_no, $ret['return_of']['order_no']);
        $this->assertSame(['paid'], [$ret['return_fee']['status']]);
        $this->assertEquals($job->total_price, $ret['return_fee']['amount']);
        $this->assertNull($ret['return_job']);

        $list = collect($this->getJson('/api/v1/courier/orders')->assertOk()->json('data.orders'));
        $this->assertSame([false, true], $list->sortBy('is_return')->pluck('is_return')->values()->all());
        $this->assertSame($parent->order_no, $list->firstWhere('is_return', true)['return_of']['order_no']);
    }

    public function test_the_timeline_follows_the_parcel_home_or_says_the_return_failed(): void
    {
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'wallet']), $driver);
        $job = $this->returnJob($parent);
        Sanctum::actingAs($customer);
        $keys = fn () => array_column($this->getJson("/api/v1/courier/orders/{$parent->id}")->json('data.timeline'), 'key');

        $this->assertContains('return_started', $keys());
        $this->assertNotContains('returned', $keys());

        $this->handBack($job, $driver);
        $this->assertSame('returned', $this->getJson("/api/v1/courier/orders/{$parent->id}")->json('data.return_job.state'));
        $this->assertContains('returned', $keys());

        $other = $this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'cash']), $driver);
        $failing = $this->returnJob($other);
        $home = $this->home($failing);
        $this->arriveAt($driver, $home);
        app(CourierStopService::class)->fail($driver, $home->id, 'other');
        $this->assertSame('failed', $this->getJson("/api/v1/courier/orders/{$other->id}")->json('data.return_job.state'));
        $this->assertContains('return_failed', array_column($this->getJson("/api/v1/courier/orders/{$other->id}")->json('data.timeline'), 'key'));
    }

    public function test_a_cancelled_job_still_has_no_return_and_no_return_block(): void
    {
        $customer = $this->makeCustomer(1000);
        $order = $this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'cash']);
        Sanctum::actingAs($customer);

        $data = $this->getJson("/api/v1/courier/orders/{$order->id}")->json('data');

        $this->assertNull($data['return_job']);
        $this->assertNull($data['return_of']);
    }

    // ---- the public tracking page -----------------------------------------------------------

    public function test_public_tracking_shows_the_return_state_and_never_the_sender_code(): void
    {
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(), $driver);
        $job = $this->returnJob($parent);

        $data = $this->getJson("/track/{$parent->tracking_token}/data")->assertOk()->json('data');
        $this->assertSame('returning', $data['return_state']);
        $this->assertContains('return_started', array_column($data['timeline'], 'key'));
        $this->assertStringNotContainsString((string) $this->home($job)->otp, json_encode($data));

        $this->handBack($job, $driver);
        $this->assertSame('returned', $this->getJson("/track/{$parent->tracking_token}/data")->json('data.return_state'));

        $plain = $this->oneDrop();
        $this->assertNull($this->getJson("/track/{$plain->tracking_token}/data")->json('data.return_state'));
    }

    // ---- admin: what the order page shows ---------------------------------------------------

    public function test_the_admin_pages_link_the_two_jobs_and_flag_the_return(): void
    {
        $this->withoutMiddleware();
        $parent = $this->attempt($this->oneDrop(['payment_method' => 'cash']), $this->makeDriver());
        $job = $this->returnJob($parent);

        $p = $this->get("/courier/admin/orders/view/{$parent->id}", $this->inertia)->assertOk()->json('props.order');
        $this->assertSame([$job->order_no], array_column($p['return_jobs'], 'order_no'));
        $this->assertNull($p['return_of']);
        $this->assertFalse($p['can_start_return'], 'one is already on its way');

        $r = $this->get("/courier/admin/orders/view/{$job->id}", $this->inertia)->assertOk()->json('props.order');
        $this->assertSame($parent->order_no, $r['return_of']['order_no']);
        $this->assertSame('cash', $r['return_of']['fee_status']);
        $this->assertTrue($r['return_of']['can_waive']);
        $this->assertFalse($r['return_of']['can_collect']);

        $rows = collect($this->getJson('/courier/admin/orders/list')->assertOk()->json('results'));
        $this->assertTrue($rows->firstWhere('id', $job->id)['is_return']);
        $this->assertFalse($rows->firstWhere('id', $parent->id)['is_return']);
    }

    public function test_a_failed_return_is_labelled_in_the_review_queue(): void
    {
        $this->withoutMiddleware();
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(), $driver);
        $job = $this->returnJob($parent);
        $home = $this->home($job);
        $this->arriveAt($driver, $home);
        app(CourierStopService::class)->fail($driver, $home->id, 'other');

        $row = collect($this->getJson('/courier/admin/failures/list')->assertOk()->json('results'))->firstWhere('id', $job->id);

        $this->assertNotNull($row, 'the failed return is in the queue');
        $this->assertTrue($row['is_return']);
        $this->assertSame($parent->order_no, $row['return_of_no']);
    }

    // ---- admin: start a return by hand ------------------------------------------------------

    public function test_an_admin_can_start_a_return_for_a_failure_the_rules_leave_to_a_human(): void
    {
        $customer = $this->makeCustomer(1000);
        $parent = $this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'wallet']), $this->makeDriver(), ['other']);
        $this->assertNull($this->returnJob($parent), 'an "other" failure does not return by itself');
        $this->withoutMiddleware();

        $props = $this->get("/courier/admin/orders/view/{$parent->id}", $this->inertia)->json('props.order');
        $this->assertTrue($props['can_start_return']);

        $res = $this->postJson("/courier/admin/orders/{$parent->id}/start-return")->assertOk();
        $job = CourierOrder::query()->findOrFail($res->json('return_job_id'));
        $this->assertSame($parent->id, $job->return_of_order_id);
        $this->assertSame('assigned', $job->status);
        $this->assertSame($parent->claimed_by_driver_id, $job->claimed_by_driver_id);

        $this->postJson("/courier/admin/orders/{$parent->id}/start-return")
            ->assertStatus(409)->assertJsonPath('error_code', 'nothing_to_return');
    }

    public function test_a_manual_return_works_with_the_feature_off_and_again_after_a_failed_one(): void
    {
        $this->withoutMiddleware();
        $this->setting('courier_return_enabled', '0');
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(['payment_method' => 'cash']), $driver);

        $first = CourierOrder::query()->findOrFail($this->postJson("/courier/admin/orders/{$parent->id}/start-return")->assertOk()->json('return_job_id'));
        $home = $this->home($first);
        $this->arriveAt($driver, $home);
        app(CourierStopService::class)->fail($driver, $home->id, 'other');

        $second = $this->postJson("/courier/admin/orders/{$parent->id}/start-return")->assertOk()->json('return_job_id');
        $this->assertNotSame($first->id, $second, 'a new attempt after the first one failed');

        $done = CourierOrder::query()->findOrFail($second);
        $this->handBack($done, $driver);
        $this->postJson("/courier/admin/orders/{$parent->id}/start-return")->assertStatus(409);
    }

    public function test_a_return_cannot_be_started_for_a_return_job_a_marketplace_job_or_an_open_job(): void
    {
        $this->withoutMiddleware();
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(), $driver);
        $job = $this->returnJob($parent);
        $market = $this->attempt($this->oneDrop(['source_type' => 'ecommerce', 'source_id' => 's1', 'payment_method' => 'platform_funded']), $driver, ['other']);
        $open = $this->oneDrop();

        foreach ([$job, $market, $open] as $order) {
            $this->postJson("/courier/admin/orders/{$order->id}/start-return")->assertStatus(409)->assertJsonPath('error_code', 'return_not_possible');
        }
    }

    // ---- admin: the fee ---------------------------------------------------------------------

    public function test_waiving_a_wallet_fee_refunds_it_and_the_driver_is_still_paid_by_the_platform(): void
    {
        $this->withoutMiddleware();
        $customer = $this->makeCustomer(1000);
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'wallet']), $driver);
        $job = $this->returnJob($parent);
        $this->assertEqualsWithDelta(1000 - (float) $job->total_price, $this->walletBalance($customer->id), 0.01);

        $this->postJson("/courier/admin/orders/{$job->id}/return-fee/waive")->assertOk();

        $fresh = $job->fresh();
        $this->assertSame('waived', $fresh->return_fee_status);
        $this->assertSame('platform_funded', $fresh->payment_method);
        $this->assertFalse($fresh->is_paid);
        $this->assertEqualsWithDelta(1000, $this->walletBalance($customer->id), 0.01, 'the fee went back');

        $before = $this->driverWallet($driver);
        $this->handBack($job, $driver);
        $this->assertEqualsWithDelta((float) $job->driver_amount, $this->driverWallet($driver) - $before, 0.01, 'the driver still earned the return fee share');

        $this->postJson("/courier/admin/orders/{$job->id}/return-fee/waive")->assertOk(); // idempotent
        $this->assertEqualsWithDelta(1000, $this->walletBalance($customer->id), 0.01, 'not refunded twice');
    }

    public function test_waiving_a_cash_fee_before_the_handover_means_the_driver_collects_nothing(): void
    {
        $this->withoutMiddleware();
        $driver = $this->makeDriver();
        $parent = $this->attempt($this->oneDrop(['payment_method' => 'cash']), $driver);
        $job = $this->returnJob($parent);

        $this->postJson("/courier/admin/orders/{$job->id}/return-fee/waive")->assertOk();
        $before = $this->driverWallet($driver);
        $this->handBack($job, $driver);

        $this->assertEqualsWithDelta((float) $job->driver_amount, $this->driverWallet($driver) - $before, 0.01, 'paid by the platform');
        $this->assertEqualsWithDelta(0, (float) \App\Models\Driver\Cod\DriverCodBalance::query()->where('driver_id', $driver->id)->value('outstanding_amount'), 0.001, 'no cash fee was collected, so none is owed');
    }

    public function test_a_cash_fee_the_driver_already_collected_cannot_be_waived(): void
    {
        $this->withoutMiddleware();
        $driver = $this->makeDriver();
        $job = $this->returnJob($this->attempt($this->oneDrop(['payment_method' => 'cash']), $driver));
        $this->handBack($job, $driver);

        $this->postJson("/courier/admin/orders/{$job->id}/return-fee/waive")->assertStatus(409)->assertJsonPath('error_code', 'already_collected');
        $this->assertSame('cash', $job->fresh()->return_fee_status);

        $this->postJson("/courier/admin/orders/{$this->oneDrop()->id}/return-fee/waive")->assertStatus(409)->assertJsonPath('error_code', 'not_a_return_job');
    }

    public function test_an_unpaid_fee_can_be_collected_once_the_wallet_can_cover_it_or_waived(): void
    {
        $this->withoutMiddleware();
        $this->setting('courier_return_fee_percent', '400');
        $customer = $this->makeCustomer(100);
        $parent = $this->attempt($this->oneDrop(['user_id' => $customer->id, 'payment_method' => 'wallet']), $this->makeDriver());
        $job = $this->returnJob($parent);
        $this->assertSame('unpaid', $job->return_fee_status);

        $this->postJson("/courier/admin/orders/{$job->id}/return-fee/collect")->assertStatus(422);
        $this->assertTrue($this->get("/courier/admin/orders/view/{$job->id}", $this->inertia)->json('props.order.return_of.can_collect'));

        UserWallet::query()->where('user_id', $customer->id)->update(['amount_balance' => 5000]);
        $this->postJson("/courier/admin/orders/{$job->id}/return-fee/collect")->assertOk();
        $this->assertSame('paid', $job->fresh()->return_fee_status);
        $this->assertFalse($this->get("/courier/admin/orders/view/{$job->id}", $this->inertia)->json('props.order.return_of.can_collect'));

        // Another unpaid one, waived instead.
        $parent2 = $this->attempt($this->oneDrop(['user_id' => $this->makeCustomer(100)->id, 'payment_method' => 'wallet']), $this->makeDriver());
        $job2 = $this->returnJob($parent2);
        $this->postJson("/courier/admin/orders/{$job2->id}/return-fee/waive")->assertOk();
        $this->assertEquals(0, $job2->fresh()->return_fee_due);
        $this->assertSame('waived', $job2->fresh()->return_fee_status);
    }

    public function test_these_actions_are_not_available_in_dispatcher_pro(): void
    {
        $names = collect(\Illuminate\Support\Facades\Route::getRoutes()->getRoutesByName())->keys()->filter(fn ($n) => str_starts_with($n, 'courier.pro.'))->all();

        foreach ($names as $name) {
            $this->assertStringNotContainsString('return.', $name);
        }
    }
}
