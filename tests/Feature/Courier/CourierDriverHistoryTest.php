<?php

namespace Tests\Feature\Courier;

use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;

class CourierDriverHistoryTest extends CourierTestCase
{
    private $driver;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->setting('courier-delivery-addon', '1');
        $userId = \DB::table('users')->insertGetId(['name' => 'Drv', 'mobile' => '9']);
        $this->driver = $this->makeDriver(['user_id' => $userId]);
        Sanctum::actingAs(\App\Models\User::findOrFail($userId));
    }

    private function claimed($driver = null): CourierOrder
    {
        return app(CourierPoolService::class)->claim($driver ?? $this->driver, $this->createJob(['payment_method' => 'cash'])->id);
    }

    private function delivered(): CourierOrder
    {
        $order = $this->claimed();
        $stops = app(CourierStopService::class);
        foreach ($order->stops()->orderBy('sequence')->get() as $stop) {
            $this->arriveAt($this->driver, $stop);
            $stops->complete($this->driver, $stop->id, $stop->type === 'dropoff' ? [['type' => 'photo', 'file_path' => 'p.jpg']] : []);
        }

        return CourierOrder::find($order->id);
    }

    private function failedWithFee(): CourierOrder
    {
        $order = $this->claimed();
        $stop = $order->stops()->orderBy('sequence')->first();
        $this->arriveAt($this->driver, $stop);
        app(CourierStopService::class)->fail($this->driver, $stop->id, 'sender_unavailable');

        return CourierOrder::find($order->id);
    }

    private function history(string $tab, int $page = 1)
    {
        return $this->getJson("/api/v1/courier/driver/jobs/history?tab=$tab&page=$page")->assertOk();
    }

    public function test_completed_tab_lists_delivered_jobs_with_what_they_paid(): void
    {
        $done = $this->delivered();
        $this->claimed(); // still active: not history

        $items = $this->history('completed')->json('data.items');

        $this->assertCount(1, $items);
        $this->assertSame($done->id, $items[0]['id']);
        $this->assertSame('completed', $items[0]['status']);
        $this->assertEquals((float) $done->driver_amount, $items[0]['earned']);
        $this->assertSame(1, $items[0]['delivered_parcels']);
        $this->assertNotNull($items[0]['ended_at']);
    }

    public function test_cancelled_tab_lists_failed_and_cancelled_with_the_fee_actually_paid(): void
    {
        $failed = $this->failedWithFee();
        $cancelled = $this->claimed();
        app(CourierOrderService::class)->cancel($cancelled, null, 'dispatcher');

        $items = collect($this->history('cancelled')->json('data.items'))->keyBy('id');

        $this->assertCount(2, $items);
        $this->assertSame('failed', $items[$failed->id]['status']);
        $this->assertGreaterThan(0, $items[$failed->id]['earned']);
        $this->assertEquals($items[$failed->id]['callout_fee'], $items[$failed->id]['earned']);
        $this->assertSame('cancelled', $items[$cancelled->id]['status']);
        $this->assertSame('dispatcher', $items[$cancelled->id]['cancelled_by']);
        $this->assertEquals(0, $items[$cancelled->id]['earned'], 'cancelled before arriving: no fee');
        $this->assertSame([], $this->history('completed')->json('data.items'));
    }

    public function test_only_this_drivers_jobs_and_never_a_job_given_back(): void
    {
        $other = $this->makeDriver();
        $theirs = app(CourierPoolService::class)->claim($other, $this->createJob(['payment_method' => 'cash'])->id);
        app(CourierOrderService::class)->cancel($theirs, null, 'dispatcher');
        $released = $this->claimed();
        app(CourierPoolService::class)->release($this->driver, $released->id, 'changed my mind');

        $this->assertSame([], $this->history('cancelled')->json('data.items'));
    }

    public function test_newest_first_and_paged(): void
    {
        $first = $this->delivered();
        $second = $this->delivered();
        CourierOrder::whereKey($first->id)->update(['settled_at' => now()->subDays(2)]);
        CourierOrder::whereKey($second->id)->update(['settled_at' => now()->subDay()]);

        $page1 = $this->getJson('/api/v1/courier/driver/jobs/history?tab=completed&limit=1&page=1')->assertOk()->json('data');
        $page2 = $this->getJson('/api/v1/courier/driver/jobs/history?tab=completed&limit=1&page=2')->assertOk()->json('data');

        $this->assertSame($second->id, $page1['items'][0]['id']);
        $this->assertSame($first->id, $page2['items'][0]['id']);
        $this->assertSame(2, $page1['last_page']);
    }

    public function test_the_row_carries_no_delivery_code_and_the_detail_still_opens(): void
    {
        $done = $this->delivered();

        $row = $this->history('completed')->json('data.items.0');
        $this->assertArrayNotHasKey('otp', $row);

        $detail = $this->getJson("/api/v1/courier/driver/jobs/{$done->id}")->assertOk()->json('data');
        $this->assertSame('completed', $detail['status']);
        foreach ($detail['stops'] as $stop) {
            $this->assertArrayNotHasKey('otp', $stop);
        }
    }

    public function test_a_bad_tab_is_rejected(): void
    {
        $this->getJson('/api/v1/courier/driver/jobs/history?tab=everything')->assertStatus(422);
    }

    public function test_the_driver_is_told_who_cancelled_and_whether_the_customer_was_charged_without_the_amount(): void
    {
        $this->setting('courier_cancel_fee_enabled', '1');
        $this->setting('courier_cancel_fee_percent', '20');
        $this->setting('courier_cancel_free_minutes', '0');
        $customer = $this->makeCustomer(1000);
        $paid = app(CourierPoolService::class)->claim(
            $this->driver,
            $this->createJob(['payment_method' => 'wallet', 'user_id' => $customer->id])->id
        );
        CourierOrder::whereKey($paid->id)->update(['claimed_at' => now()->subMinutes(10)]);
        app(CourierOrderService::class)->cancel($paid, null, 'customer');
        $free = $this->claimed();
        app(CourierOrderService::class)->cancel($free, null, 'dispatcher');

        $items = collect($this->history('cancelled')->json('data.items'))->keyBy('id');
        $this->assertTrue($items[$paid->id]['customer_fee_charged']);
        $this->assertFalse($items[$free->id]['customer_fee_charged']);
        $this->assertArrayNotHasKey('cancellation_fee', $items[$paid->id], 'the driver is told it happened, not how much');

        $detail = $this->getJson("/api/v1/courier/driver/jobs/{$paid->id}")->assertOk()->json('data');
        $this->assertSame('customer', $detail['cancelled_by']);
        $this->assertTrue($detail['customer_fee_charged']);
        $this->assertSame('dispatcher', $this->getJson("/api/v1/courier/driver/jobs/{$free->id}")->json('data.cancelled_by'));
        $this->assertNull($this->getJson('/api/v1/courier/driver/jobs/'.$this->claimed()->id)->json('data.cancelled_by'), 'a live job has no canceller');
    }
}
