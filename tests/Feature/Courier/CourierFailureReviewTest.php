<?php

namespace Tests\Feature\Courier;

use App\Models\Payment\DriverWallet;
use App\Jobs\Notifications\SendPushNotification;
use Illuminate\Support\Facades\Bus;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierFailureReviewService;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;

class CourierFailureReviewTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->setting('courier_callout_fee_enabled', '1');
        $this->setting('courier_callout_fee_percent', '50');
        $this->setting('courier_callout_max_per_day', '3');
    }

    private function service(): CourierFailureReviewService
    {
        return app(CourierFailureReviewService::class);
    }

    /** Driver claims, arrives (verified or from far away), and the job fails with $reason. */
    private function failed(string $reason, bool $verified = true, $driver = null): array
    {
        $driver ??= $this->makeDriver();
        $order = app(CourierPoolService::class)->claim($driver, $this->createJob(['payment_method' => 'cash'])->id);
        $stop = $order->stops()->orderBy('sequence')->first();
        $verified
            ? $this->arriveAt($driver, $stop)
            : app(CourierStopService::class)->arrive($driver, $stop->id, 1.0, 1.0, 5.0);
        app(CourierStopService::class)->fail($driver, $stop->id, $reason);

        return [CourierOrder::find($order->id), $driver];
    }

    private function earned($driver): float
    {
        return (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance');
    }

    private function pending(): array
    {
        return $this->service()->query()->pluck('id')->all();
    }

    public function test_a_job_that_paid_a_fee_is_not_in_the_queue_but_unpaid_ones_are(): void
    {
        [$paid] = $this->failed('sender_unavailable');
        [$other] = $this->failed('other');
        [$far] = $this->failed('wrong_address', false);

        $queue = $this->pending();

        $this->assertNotContains($paid->id, $queue);
        $this->assertContains($other->id, $queue);
        $this->assertContains($far->id, $queue);
    }

    public function test_a_driver_who_never_arrived_is_not_in_the_queue(): void
    {
        $driver = $this->makeDriver();
        $order = app(CourierPoolService::class)->claim($driver, $this->createJob(['payment_method' => 'cash'])->id);
        app(CourierOrderService::class)->cancel($order, null, 'customer'); // never turned up

        $this->assertNotContains($order->id, $this->pending());
    }

    public function test_each_job_says_why_no_fee_was_paid(): void
    {
        [$other] = $this->failed('other');
        [$far] = $this->failed('wrong_address', false);
        $this->assertSame('reason_other', $this->service()->whyNoFee($other));
        $this->assertSame('unverified_arrival', $this->service()->whyNoFee($far));

        $driver = $this->makeDriver();
        $this->setting('courier_callout_max_per_day', '1');
        $this->failed('sender_unavailable', true, $driver);
        [$capped] = $this->failed('sender_unavailable', true, $driver);
        $this->assertSame('daily_cap', $this->service()->whyNoFee($capped));

        $this->setting('courier_callout_fee_enabled', '0');
        [$off] = $this->failed('sender_unavailable');
        $this->assertSame('disabled', $this->service()->whyNoFee($off));
    }

    public function test_a_system_cancellation_is_explained_as_such(): void
    {
        $driver = $this->makeDriver();
        $order = app(CourierPoolService::class)->claim($driver, $this->createJob(['payment_method' => 'cash'])->id);
        $this->arriveAt($driver, $order->stops()->orderBy('sequence')->first());
        app(CourierOrderService::class)->cancel($order, null, 'system');

        $this->assertContains($order->id, $this->pending());
        $this->assertSame('system_cancel', $this->service()->whyNoFee(CourierOrder::find($order->id)));

        $this->service()->approve(CourierOrder::find($order->id), 1, 1.0, 'We cancelled it on a driver who had turned up');
        $this->assertEqualsWithDelta(1.0, $this->earned($driver), 0.001, 'an admin can pay what the automatic rules never would');
    }

    public function test_approving_pays_the_driver_once_and_closes_the_job(): void
    {
        [$order, $driver] = $this->failed('other');
        $fee = $this->service()->suggestedFee($order);
        $this->assertEqualsWithDelta((float) $order->driver_amount / 2, $fee, 0.01);

        $done = $this->service()->approve($order, 7, $fee, 'Recipient confirmed by phone');

        $this->assertSame('approved', $done->failure_review_status);
        $this->assertSame(7, (int) $done->failure_reviewed_by);
        $this->assertSame('Recipient confirmed by phone', $done->failure_review_note);
        $this->assertEquals($fee, (float) $done->callout_fee);
        $this->assertEqualsWithDelta($fee, $this->earned($driver), 0.001);
        $this->assertNotContains($order->id, $this->pending());
        $this->assertContains($order->id, $this->service()->query(true)->pluck('id')->all(), 'it moves to the reviewed list, still showing what was paid');

        $this->expectException(CourierException::class);
        $this->service()->approve($order, 7, $fee, 'again');
    }

    public function test_a_second_approval_never_pays_twice(): void
    {
        [$order, $driver] = $this->failed('other');
        $this->service()->approve($order, 1, 2.0, 'ok');

        try {
            $this->service()->approve($order, 1, 2.0, 'ok');
        } catch (CourierException $e) {
            $this->assertSame('already_reviewed', $e->errorCode);
        }

        $this->assertEqualsWithDelta(2.0, $this->earned($driver), 0.001);
    }

    public function test_the_amount_is_bounded_by_the_drivers_normal_pay(): void
    {
        [$order, $driver] = $this->failed('other');

        foreach ([0.0, -1.0, (float) $order->driver_amount + 0.01] as $bad) {
            try {
                $this->service()->approve($order, 1, $bad, 'x');
                $this->fail("Should refuse $bad");
            } catch (CourierException $e) {
                $this->assertSame('callout_amount_invalid', $e->errorCode);
            }
        }
        $this->assertEquals(0, $this->earned($driver));
        $this->assertNull(CourierOrder::find($order->id)->failure_review_status, 'a refused approval leaves it waiting');

        $this->service()->approve($order, 1, (float) $order->driver_amount, 'full pay');
        $this->assertEqualsWithDelta((float) $order->driver_amount, $this->earned($driver), 0.001);
    }

    public function test_dismissing_pays_nothing_and_records_who_and_why(): void
    {
        [$order, $driver] = $this->failed('other');

        $done = $this->service()->dismiss($order, 9, 'Driver left early');

        $this->assertSame('dismissed', $done->failure_review_status);
        $this->assertSame('Driver left early', $done->failure_review_note);
        $this->assertEquals(0, $this->earned($driver));
        $this->assertEquals(0, (float) $done->callout_fee);
        $this->assertNotContains($order->id, $this->pending());
    }

    public function test_a_job_that_is_not_waiting_cannot_be_reviewed(): void
    {
        [$paid] = $this->failed('sender_unavailable');

        $this->expectException(CourierException::class);
        $this->service()->approve($paid, 1, 1.0, 'extra');
    }

    public function test_a_normal_completed_job_cannot_be_reviewed(): void
    {
        $driver = $this->makeDriver();
        $order = app(CourierPoolService::class)->claim($driver, $this->createJob(['payment_method' => 'cash'])->id);

        $this->expectException(CourierException::class);
        $this->service()->dismiss($order, 1, 'nope');
    }

    public function test_the_admin_endpoints_list_explain_and_act(): void
    {
        $this->withoutMiddleware();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $admin = $this->makeCustomer(0, 'Admin');
        Sanctum::actingAs($admin);
        [$order, $driver] = $this->failed('other');

        $row = $this->getJson('/courier/admin/failures/list')->assertOk()->json('results.0');
        $this->assertSame($order->id, $row['id']);
        $this->assertSame('reason_other', $row['why_no_fee']);
        $this->assertSame('other', $row['failed_stop']['reason']);
        $this->assertEqualsWithDelta((float) $order->driver_amount / 2, $row['suggested_fee'], 0.01);

        $this->postJson("/courier/admin/failures/{$order->id}/approve", ['amount' => 1.5])->assertStatus(422)->assertJsonValidationErrors(['note']);
        $this->postJson("/courier/admin/failures/{$order->id}/approve", ['amount' => 1.5, 'note' => 'verified by call'])->assertOk()->assertJsonPath('success', true);
        $this->postJson("/courier/admin/failures/{$order->id}/dismiss", ['note' => 'x'])->assertStatus(409)->assertJsonPath('error_code', 'already_reviewed');

        $this->assertEqualsWithDelta(1.5, $this->earned($driver), 0.001);
        $this->assertSame($admin->id, (int) CourierOrder::find($order->id)->failure_reviewed_by);
        $this->assertSame([], $this->getJson('/courier/admin/failures/list')->json('results'));
        $this->assertSame($order->id, $this->getJson('/courier/admin/failures/list?review=reviewed')->json('results.0.id'));
    }

    private function pushableDriver()
    {
        $userId = \DB::table('users')->insertGetId(['name' => 'D', 'mobile' => (string) random_int(100000, 999999), 'fcm_token' => 'tok']);

        return $this->makeDriver(['user_id' => $userId]);
    }

    public function test_the_driver_is_told_when_a_fee_is_approved(): void
    {
        Bus::fake([SendPushNotification::class]);
        $this->setting('currency_symbol', '₹');
        $driver = $this->pushableDriver();
        [$order] = $this->failed('other', true, $driver);

        $this->service()->approve($order, 1, 2.5, 'ok');

        Bus::assertDispatched(SendPushNotification::class, function ($job) use ($driver, $order) {
            $p = new \ReflectionObject($job);
            $get = function (string $name) use ($p, $job) {
                $prop = $p->getProperty($name);
                $prop->setAccessible(true);

                return $prop->getValue($job);
            };

            return $get('user')->id === $driver->user_id
                && str_contains($get('body'), '₹2.50')
                && str_contains($get('body'), $order->order_no)
                && $get('data')['push_type'] === 'courier_callout_fee';
        });
    }

    public function test_nothing_is_sent_for_a_dismissal_or_a_refused_approval(): void
    {
        Bus::fake([SendPushNotification::class]);
        $driver = $this->pushableDriver();
        [$order] = $this->failed('other', true, $driver);

        try {
            $this->service()->approve($order, 1, 9999, 'too much');
        } catch (CourierException) {
        }
        $this->service()->dismiss($order, 1, 'no');

        Bus::assertNotDispatched(SendPushNotification::class);
    }

    public function test_a_driver_without_a_push_token_is_still_paid(): void
    {
        Bus::fake([SendPushNotification::class]);
        [$order, $driver] = $this->failed('other'); // makeDriver has no fcm token

        $this->service()->approve($order, 1, 2.0, 'ok');

        Bus::assertNotDispatched(SendPushNotification::class);
        $this->assertEqualsWithDelta(2.0, $this->earned($driver), 0.001);
    }

    public function test_a_failing_push_never_undoes_the_payment(): void
    {
        $driver = $this->pushableDriver();
        [$order] = $this->failed('other', true, $driver);
        \Illuminate\Support\Facades\Queue::shouldReceive('push')->andThrow(new \RuntimeException('queue down'));
        Bus::swap(new class {
            public function dispatch() { throw new \RuntimeException('bus down'); }
            public function __call($m, $a) { throw new \RuntimeException('bus down'); }
        });

        $done = $this->service()->approve($order, 1, 2.0, 'ok');

        $this->assertSame('approved', $done->failure_review_status);
        $this->assertEqualsWithDelta(2.0, $this->earned($driver), 0.001);
    }

    public function test_the_symbol_comes_from_the_drivers_service_location_before_the_platform_default(): void
    {
        Bus::fake([SendPushNotification::class]);
        \Schema::create('service_locations', function ($t) {
            $t->string('id')->primary();
            $t->string('currency_symbol')->nullable();
            $t->softDeletes();
        });
        \DB::table('service_locations')->insert(['id' => 'loc-uk', 'currency_symbol' => '£']);
        $this->setting('currency_symbol', '₹');
        $userId = \DB::table('users')->insertGetId(['name' => 'D', 'mobile' => '777', 'fcm_token' => 'tok']);
        $driver = $this->makeDriver(['user_id' => $userId, 'service_location_id' => 'loc-uk']);
        [$order] = $this->failed('other', true, $driver);

        $this->service()->approve($order, 1, 2.5, 'ok');

        Bus::assertDispatched(SendPushNotification::class, function ($job) {
            $p = (new \ReflectionObject($job))->getProperty('body');
            $p->setAccessible(true);

            return str_contains($p->getValue($job), '£2.50') && ! str_contains($p->getValue($job), '₹');
        });
    }
}
