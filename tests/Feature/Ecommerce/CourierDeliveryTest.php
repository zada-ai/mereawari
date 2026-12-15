<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierStopService;
use Modules\Ecommerce\Models\EcommerceRefundRequest;
use Modules\Ecommerce\Services\EcommerceCourierService;
use Modules\Ecommerce\Services\EcommerceOrderService;
use Tests\Feature\Ecommerce\Concerns\RecordsFirebase;

/**
 * Packing hands the parcel to Courier and the share follows the job: assigned, picked up (needs the seller's code),
 * delivered (needs the customer's code), or failed/unavailable, with the money and stock consequences of each.
 */
class CourierDeliveryTest extends EcommerceCourierTestCase
{
    use RecordsFirebase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->recordFirebase();
    }

    private function stops(): CourierStopService
    {
        return app(CourierStopService::class);
    }

    private function thrownCode(callable $fn): ?string
    {
        try {
            $fn();
        } catch (CourierException $e) {
            return $e->errorCode;
        }

        return null;
    }

    // ------------------------------------------------------------------ handoff

    public function test_packing_creates_one_platform_funded_courier_job_at_the_price_the_customer_saw(): void
    {
        $sub = $this->packed('cod');
        $sub->refresh();
        $job = $this->courierJob($sub);

        $this->assertSame('awaiting_courier', $sub->status->value);
        $this->assertSame($job->id, $sub->courier_order_id);
        $this->assertNotNull($sub->handed_off_at);
        $this->assertSame('ecommerce_sub_order', $job->source_type);
        $this->assertSame((string) $sub->id, $job->source_id);
        $this->assertSame('forward', $job->leg);
        $this->assertSame('platform_funded', $job->payment_method);
        $this->assertSame('platform_managed', $job->cod_payout_status, 'no goods payout to anyone from Courier');
        $this->assertNull($job->user_id);
        $this->assertSame('pooled', $job->status);
        $this->assertEqualsWithDelta(now()->addMinutes(30)->timestamp, $job->pool_expires_at->timestamp, 5);

        $this->assertEquals($sub->courier_total_price, (float) $job->total_price, 'the fee snapshot, not today\'s quote');
        $this->assertEquals($sub->courier_driver_amount, (float) $job->driver_amount);
        $this->assertGreaterThan(0, $sub->courier_driver_amount);

        [$pickup, $drop] = [$job->stops[0], $job->stops[1]];
        $this->assertSame($sub->pickup_code, $pickup->otp);
        $this->assertSame($sub->delivery_code, $drop->otp);
        $this->assertEquals($sub->total, (float) $drop->cod_amount, 'cash on delivery collects this share\'s whole total');
        $this->assertSame('One', $pickup->contact_name);
        $this->assertSame('8880001', $pickup->contact_mobile);
        $this->assertSame('12 MG Road', $drop->address);
    }

    public function test_a_prepaid_order_collects_no_cash_at_the_door(): void
    {
        $sub = $this->packed('wallet');
        $this->assertEquals(0.0, (float) $this->courierJob($sub)->stops[1]->cod_amount);
    }

    public function test_handing_over_twice_makes_one_job(): void
    {
        $sub = $this->packed();
        $courier = app(EcommerceCourierService::class);

        $courier->handoff($sub->id);
        $courier->handoff($sub->id);

        $this->assertSame(1, CourierOrder::query()->where('source_type', 'ecommerce_sub_order')->count());
    }

    public function test_the_seller_is_told_nothing_extra_until_a_driver_is_assigned_and_then_gets_the_pickup_code(): void
    {
        $sub = $this->packed();
        $sub->refresh();
        $before = count($this->pushesTo('seller-token'));

        $this->claimAndPickUpStep1($sub);

        $pushes = $this->pushesTo('seller-token');
        $this->assertCount($before + 1, $pushes);
        $this->assertStringContainsString('Pickup code: '.$sub->pickup_code, collect($pushes)->last()['body']);
        $this->assertStringContainsString('Ravi', collect($pushes)->last()['body']);
        $this->assertSame('courier_assigned', $sub->fresh()->status->value);
        $this->assertSame('Ravi', $sub->fresh()->driver_name);
    }

    private function claimAndPickUpStep1($sub): \App\Models\Admin\Driver
    {
        $driver = $this->makeDriver();
        app(\Modules\Courier\Services\CourierPoolService::class)->claim($driver, $this->courierJob($sub)->id);

        return $driver;
    }

    // ------------------------------------------------------------- the journey

    public function test_pickup_needs_the_sellers_code_then_the_parcel_is_out_for_delivery(): void
    {
        $sub = $this->packed();
        $driver = $this->claimAndPickUpStep1($sub);
        $pickup = $this->courierJob($sub)->stops[0];
        $this->arriveAt($driver, $pickup);

        $this->assertSame('invalid_otp', $this->thrownCode(fn () => $this->stops()->complete($driver, $pickup->id, [['type' => 'otp', 'value' => '0000x']])));
        $this->assertSame('invalid_otp', $this->thrownCode(fn () => $this->stops()->complete($driver, $pickup->id, [])));
        $this->assertSame('courier_assigned', $sub->fresh()->status->value, 'not picked up yet');

        $this->stops()->complete($driver, $pickup->id, [['type' => 'otp', 'value' => $sub->fresh()->pickup_code]]);

        $fresh = $sub->fresh();
        $this->assertSame('out_for_delivery', $fresh->status->value);
        $this->assertNotNull($fresh->picked_up_at);
        $push = collect($this->pushesTo('customer-token'))->last();
        $this->assertStringContainsString('Delivery code: '.$fresh->delivery_code, $push['body']);
    }

    private function arriveAt($driver, $stop): void
    {
        $this->stops()->arrive($driver, $stop->id, (float) $stop->latitude, (float) $stop->longitude, 5.0);
    }

    public function test_delivery_needs_the_customers_code_and_then_pays_everyone_once(): void
    {
        $sub = $this->packed('cod');
        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub, $driver);
        $drop = $this->arriveAtDropoff($sub, $driver);

        $this->assertSame('invalid_otp', $this->thrownCode(fn () => $this->stops()->complete($driver, $drop->id, [['type' => 'otp', 'value' => '1']])));
        $this->assertSame('out_for_delivery', $sub->fresh()->status->value);

        $this->stops()->complete($driver, $drop->id, [['type' => 'otp', 'value' => $sub->fresh()->delivery_code]]);

        $fresh = $sub->fresh();
        $this->assertSame('delivered', $fresh->status->value);
        $this->assertNotNull($fresh->delivered_at);
        $this->assertContains('delivered', array_column($this->pushesTo('customer-token'), 'data') ? array_map(fn ($d) => str_replace('ecommerce_', '', $d['type']), array_column($this->pushesTo('customer-token'), 'data')) : []);

        $job = $this->courierJob($sub);
        $this->assertSame('completed', $job->status);
        $this->assertNotNull($job->settled_at);
        $this->assertSame(1, DB::table('driver_wallet_history')->where('transaction_id', $job->id)->count(), 'driver paid once');
        $this->assertEquals($sub->courier_driver_amount, (float) DB::table('driver_wallet_history')->where('transaction_id', $job->id)->value('amount'));
        $this->assertEquals(0, (float) $job->cod_payout_amount, 'no goods payout to anyone');
        $this->assertNotSame('held', $job->cod_payout_status);
    }

    public function test_cash_on_delivery_puts_the_whole_amount_on_the_drivers_cash_ledger(): void
    {
        $sub = $this->packed('cod');
        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub, $driver);
        $drop = $this->arriveAtDropoff($sub, $driver);
        $this->stops()->complete($driver, $drop->id, [['type' => 'otp', 'value' => $sub->fresh()->delivery_code]]);

        $owed = (float) DB::table('driver_cash_ledger')->where('driver_id', $driver->id)->where('entry_type', 'remittance_due')->sum('amount');
        $this->assertEquals((float) $sub->total, $owed, 'every rupee collected is owed to the platform; the driver keeps nothing');
    }

    public function test_a_prepaid_delivery_leaves_no_cash_owed(): void
    {
        $sub = $this->packed('wallet');
        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub, $driver);
        $drop = $this->arriveAtDropoff($sub, $driver);
        $this->stops()->complete($driver, $drop->id, [['type' => 'otp', 'value' => $sub->fresh()->delivery_code]]);

        $this->assertSame(0, DB::table('driver_cash_ledger')->where('driver_id', $driver->id)->count());
        $this->assertSame(1, DB::table('driver_wallet_history')->count(), 'but the driver is paid');
    }

    // ----------------------------------------------------------- failed delivery

    private function failDelivery($sub, string $reason, $driver = null): \App\Models\Admin\Driver
    {
        $driver ??= $this->makeDriver();
        $this->claimAndPickUp($sub, $driver);
        $drop = $this->arriveAtDropoff($sub, $driver);
        $this->stops()->fail($driver, $drop->id, $reason);

        return $driver;
    }

    public function test_a_customer_fault_refunds_the_items_but_keeps_the_delivery_charge_and_sends_the_goods_back(): void
    {
        $sub = $this->packed('wallet');   // 200 items + 5 handling + shipping
        $shipping = (float) $sub->shipping_fee;
        $driver = $this->failDelivery($sub, 'recipient_unavailable');

        $fresh = $sub->fresh();
        $this->assertSame('returning_to_seller', $fresh->status->value);
        $this->assertSame('customer', $fresh->delivery_fault);
        $this->assertSame('recipient_unavailable', $fresh->delivery_failure_code);
        $this->assertEquals(round((float) $sub->total - $shipping, 2), $fresh->refunded_amount, 'items + handling back, forward shipping kept');
        $this->assertEquals(5000 - $shipping, (float) DB::table('user_wallet')->value('amount_balance'));

        $return = CourierOrder::query()->find($fresh->courier_return_order_id);
        $this->assertSame('return', $return->leg);
        $this->assertSame('platform_funded', $return->payment_method);
        $this->assertSame($driver->id, (int) $return->claimed_by_driver_id, 'the driver who still holds the parcel takes it back');
        $this->assertEquals(0.0, (float) $return->stops[1]->cod_amount);
    }

    public function test_a_platform_fault_refunds_everything(): void
    {
        $sub = $this->packed('wallet');
        DB::table('courier_cancellation_reasons')->insert([
            'code' => 'vehicle_breakdown', 'actor' => 'driver', 'applies_to' => 'both', 'is_system' => false, 'requires_note' => false,
            'active' => true, 'sort_order' => 50, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->failDelivery($sub, 'vehicle_breakdown');

        $fresh = $sub->fresh();
        $this->assertSame('platform', $fresh->delivery_fault);
        $this->assertEquals((float) $sub->total, $fresh->refunded_amount);
        $this->assertEquals(5000.0, (float) DB::table('user_wallet')->value('amount_balance'));
    }

    public function test_a_failed_cash_order_refunds_nothing_because_nothing_was_collected(): void
    {
        $sub = $this->packed('cod');
        $this->failDelivery($sub, 'recipient_refused');

        $fresh = $sub->fresh();
        $this->assertSame('returning_to_seller', $fresh->status->value);
        $this->assertSame(0.0, $fresh->refunded_amount);
        $this->assertSame(0, DB::table('user_wallet_history')->count());
        $this->assertSame(0, EcommerceRefundRequest::query()->count());
    }

    public function test_a_failed_online_order_queues_the_partial_gateway_refund_once(): void
    {
        $order = $this->place('online');
        $payment = \App\Models\Payment\PaymentRequest::query()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $this->user->id, 'amount' => $order->grand_total, 'payment_for' => 'ecommerce',
            'status' => 'S', 'ecommerce_order_id' => $order->id, 'is_paid' => true,
        ]);
        app(\Modules\Ecommerce\Services\EcommercePaymentSettlementService::class)->settle($payment, app(\Kreait\Firebase\Contract\Database::class));
        $sub = $order->subOrders[0];
        app(EcommerceOrderService::class)->confirm($sub->id, $this->seller->id);
        app(EcommerceOrderService::class)->pack($sub->id, $this->seller->id);
        $this->failDelivery($sub->fresh(), 'wrong_address');

        $refund = EcommerceRefundRequest::query()->sole();
        $this->assertEquals(round((float) $sub->total - (float) $sub->shipping_fee, 2), $refund->refund_amount);
        $this->assertSame('delivery:'.$sub->id, $refund->reference);

        app(EcommerceCourierService::class)->sync((string) $sub->id);   // a repeat changes nothing
        $this->assertSame(1, EcommerceRefundRequest::query()->count());
    }

    public function test_completing_the_return_puts_the_goods_back_on_the_shelf(): void
    {
        $sub = $this->packed('cod', 2);
        $this->assertSame(18, $this->variant()->fresh()->stock_qty, 'packing consumed 2');
        $driver = $this->failDelivery($sub, 'recipient_refused');

        $return = CourierOrder::query()->with('stops')->find($sub->fresh()->courier_return_order_id);
        [$pickup, $drop] = [$return->stops[0], $return->stops[1]];
        $this->stops()->arrive($driver, $pickup->id, (float) $pickup->latitude, (float) $pickup->longitude, 5.0);
        $this->stops()->complete($driver, $pickup->id, []);
        $this->stops()->arrive($driver, $drop->id, (float) $drop->latitude, (float) $drop->longitude, 5.0);
        $this->stops()->complete($driver, $drop->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);

        $fresh = $sub->fresh();
        $this->assertSame('returned_to_seller', $fresh->status->value);
        $this->assertNotNull($fresh->returned_at);
        $this->assertSame(20, $this->variant()->fresh()->stock_qty, 'back on the shelf');
    }

    // ------------------------------------------------------------ no courier

    private function expireTheOffer($sub): void
    {
        DB::table('courier_orders')->where('id', $sub->fresh()->courier_order_id)->update(['pool_expires_at' => now()->subMinute()]);
        app(\Modules\Courier\Services\CourierPoolService::class)->expireStale();
    }

    public function test_when_nobody_takes_the_job_the_share_becomes_unavailable_and_everyone_is_told(): void
    {
        $sub = $this->packed('wallet');
        $this->expireTheOffer($sub);

        $fresh = $sub->fresh();
        $this->assertSame('courier_unavailable', $fresh->status->value);
        $this->assertNotNull($fresh->courier_unavailable_at);
        $this->assertStringContainsString('No courier', collect($this->pushesTo('seller-token'))->last()['title']);
        $this->assertStringContainsString('cancel for a full refund', collect($this->pushesTo('customer-token'))->last()['body']);
    }

    public function test_the_customer_can_cancel_a_share_nobody_collected_for_a_full_refund(): void
    {
        $sub = $this->packed('wallet', 2);
        $this->expireTheOffer($sub);

        app(EcommerceOrderService::class)->cancelByCustomer($sub->id, $this->user);

        $fresh = $sub->fresh();
        $this->assertSame('cancelled', $fresh->status->value);
        $this->assertEquals((float) $sub->total, $fresh->refunded_amount, 'shipping included: nothing was picked up');
        $this->assertEquals(5000.0, (float) DB::table('user_wallet')->value('amount_balance'));
        $this->assertSame(20, $this->variant()->fresh()->stock_qty, 'stock restored');
    }

    public function test_an_admin_can_offer_the_job_again_at_the_same_price(): void
    {
        $sub = $this->packed('cod');
        $this->expireTheOffer($sub);

        app(EcommerceCourierService::class)->retry($sub->id);

        $fresh = $sub->fresh();
        $this->assertSame('awaiting_courier', $fresh->status->value);
        $this->assertNull($fresh->courier_unavailable_at);
        $legs = CourierOrder::query()->where('source_id', (string) $sub->id)->pluck('leg')->sort()->values()->all();
        $this->assertSame(['forward', 'forward_2'], $legs);
        $this->assertEquals($sub->courier_driver_amount, (float) $this->courierJob($sub)->driver_amount);
    }

    public function test_a_failed_pickup_makes_the_share_unavailable_not_failed_delivery(): void
    {
        $sub = $this->packed('wallet');
        $driver = $this->claimAndPickUpStep1($sub);
        $pickup = $this->courierJob($sub)->stops[0];
        $this->arriveAt($driver, $pickup);
        $this->stops()->fail($driver, $pickup->id, 'sender_unavailable');

        $this->assertSame('courier_unavailable', $sub->fresh()->status->value);
        $this->assertSame(0.0, $sub->fresh()->refunded_amount, 'the goods never left; nothing is refunded by itself');
    }

    public function test_an_admin_cancel_withdraws_the_job_restocks_and_refunds_in_full(): void
    {
        $sub = $this->packed('wallet', 2);

        app(EcommerceOrderService::class)->adminCancel($sub->id, 'Seller closed down');

        $fresh = $sub->fresh();
        $this->assertSame('cancelled', $fresh->status->value);
        $this->assertSame('admin', $fresh->cancelled_by);
        $this->assertSame('cancelled', $this->courierJob($sub)->status, 'the courier job is withdrawn');
        $this->assertEquals((float) $sub->total, $fresh->refunded_amount);
        $this->assertSame(20, $this->variant()->fresh()->stock_qty);
    }

    // ---------------------------------------------------- repair + switched off

    public function test_the_sweep_repairs_a_missed_event(): void
    {
        $sub = $this->packed('cod');
        $driver = $this->makeDriver();
        // The job moves on without the event reaching us (as if the listener had failed).
        DB::table('courier_orders')->where('id', $sub->fresh()->courier_order_id)->update(['status' => 'assigned', 'claimed_by_driver_id' => $driver->id, 'claimed_at' => now()]);
        $this->assertSame('awaiting_courier', $sub->fresh()->status->value);

        $result = app(EcommerceCourierService::class)->sweep();

        $this->assertSame('courier_assigned', $sub->fresh()->status->value);
        $this->assertGreaterThanOrEqual(1, $result['synced']);
    }

    public function test_a_handoff_that_failed_is_retried_by_the_sweep(): void
    {
        \App\Models\Setting::query()->where('name', 'courier-delivery-addon')->update(['value' => '0']);   // Courier switched off at pack time
        $sub = $this->packed('cod');
        $this->assertSame('packed', $sub->fresh()->status->value);
        $this->assertNull($sub->fresh()->courier_order_id);

        \App\Models\Setting::query()->where('name', 'courier-delivery-addon')->update(['value' => '1']);
        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['packed_at' => now()->subMinutes(10)]);
        $result = app(EcommerceCourierService::class)->sweep();

        $this->assertSame(1, $result['handed_off']);
        $this->assertSame('awaiting_courier', $sub->fresh()->status->value);
    }

    public function test_with_the_marketplace_courier_switch_off_a_packed_share_stays_packed(): void
    {
        \App\Models\Setting::query()->updateOrCreate(['name' => 'ecommerce_use_courier'], ['value' => '0']);
        $sub = $this->packed('cod');
        $this->assertSame('packed', $sub->fresh()->status->value);
        $this->assertSame(0, CourierOrder::query()->count());
    }

    public function test_marketplace_jobs_are_invisible_to_the_customer_parcel_list(): void
    {
        $sub = $this->packed('cod');
        \Laravel\Sanctum\Sanctum::actingAs($this->user);

        $this->getJson('/api/v1/courier/orders')->assertOk()->assertJsonCount(0, 'data.orders');
        $this->assertNotNull($sub->fresh()->courier_order_id);
    }

    // --------------------------------------------------------------- the APIs

    public function test_the_seller_sees_courier_stages_under_one_tab_with_the_pickup_code_until_collection(): void
    {
        $sub = $this->packed('cod');
        \Modules\Ecommerce\Models\EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $this->seller->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        \Laravel\Sanctum\Sanctum::actingAs(\App\Models\User::query()->findOrFail($this->seller->user_id));

        $list = $this->getJson('/api/v1/ecommerce/store/orders?tab=packed')->assertOk()->json();
        $this->assertSame(['new' => 0, 'to_pack' => 0, 'packed' => 1, 'history' => 0], $list['meta']['counts']);
        $this->assertSame('awaiting_courier', $list['data'][0]['status']);
        $this->assertSame($sub->fresh()->pickup_code, $list['data'][0]['courier']['pickup_code']);

        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub, $driver);
        $afterPickup = $this->getJson("/api/v1/ecommerce/store/orders/{$sub->id}")->assertOk()->json('data');
        $this->assertSame('out_for_delivery', $afterPickup['status']);
        $this->assertNull($afterPickup['courier']['pickup_code'], 'no longer needed');
        $this->assertSame('Ravi', $afterPickup['courier']['driver_name']);

        $drop = $this->arriveAtDropoff($sub, $driver);
        $this->stops()->complete($driver, $drop->id, [['type' => 'otp', 'value' => $sub->fresh()->delivery_code]]);
        $history = $this->getJson('/api/v1/ecommerce/store/orders?tab=history')->json();
        $this->assertSame('delivered', $history['data'][0]['status']);
        $this->assertSame(1, $history['meta']['counts']['history']);
    }

    public function test_the_customer_sees_the_courier_and_the_delivery_code_on_the_order(): void
    {
        $sub = $this->packed('cod');
        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub, $driver);
        \Laravel\Sanctum\Sanctum::actingAs($this->user);

        $json = $this->getJson('/api/v1/ecommerce/orders/'.$sub->ecommerce_order_id)->assertOk()->json('data');
        $this->assertSame('out_for_delivery', $json['status']);
        $share = $json['sub_orders'][0];
        $this->assertSame('out_for_delivery', $share['status']);
        $this->assertSame('Ravi', $share['courier']['driver_name']);
        $this->assertNotNull($share['courier']['picked_up_at']);
        $this->assertSame($sub->fresh()->delivery_code, $share['delivery_code']);
        $this->assertFalse($share['can_cancel'], 'too late to cancel once it is on the road');

        $drop = $this->arriveAtDropoff($sub, $driver);
        $this->stops()->complete($driver, $drop->id, [['type' => 'otp', 'value' => $sub->fresh()->delivery_code]]);
        $done = $this->getJson('/api/v1/ecommerce/orders/'.$sub->ecommerce_order_id)->json('data');
        $this->assertSame('delivered', $done['status']);
        $this->assertNotNull($done['sub_orders'][0]['courier']['delivered_at']);
    }

    public function test_a_unavailable_share_offers_cancel_to_the_customer(): void
    {
        $sub = $this->packed('cod');
        $this->expireTheOffer($sub);
        \Laravel\Sanctum\Sanctum::actingAs($this->user);

        $json = $this->getJson('/api/v1/ecommerce/orders/'.$sub->ecommerce_order_id)->json('data');
        $this->assertTrue($json['sub_orders'][0]['can_cancel']);
        $this->assertNotNull($json['sub_orders'][0]['courier']['waiting_since']);
        $this->postJson("/api/v1/ecommerce/orders/{$sub->ecommerce_order_id}/sub-orders/{$sub->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    }

    public function test_the_customer_feed_follows_every_stage_without_personal_data(): void
    {
        $sub = $this->packed('cod');
        $path = 'ecommerce-customer-orders/'.$this->user->id.'/'.$sub->ecommerce_order_id;
        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub, $driver);

        $node = $this->tree[$path];
        $this->assertSame('out_for_delivery', $node['status']);
        $this->assertSame('out_for_delivery', $node['subs'][(string) $sub->id]['status']);
        $json = json_encode($node);
        $this->assertStringNotContainsString('Ravi', $json);
        $this->assertStringNotContainsString($sub->fresh()->delivery_code, $json);
    }

    public function test_the_admin_orders_page_lists_what_needs_attention_and_acts_on_it(): void
    {
        $stuck = $this->packed('wallet');
        $this->expireTheOffer($stuck);
        $fine = $this->packed('cod');
        $admin = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Admin']));
        \Laravel\Sanctum\Sanctum::actingAs($admin);
        $this->withoutMiddleware();

        $rows = $this->getJson('/ecommerce/admin/orders/list?status=needs_attention')->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame($stuck->id, $rows[0]['id']);
        $this->assertTrue($rows[0]['can_retry']);
        $this->assertSame(2, count($this->getJson('/ecommerce/admin/orders/list')->json('data')));

        $this->postJson("/ecommerce/admin/orders/{$stuck->id}/retry-courier")->assertOk()->assertJsonPath('status', 'awaiting_courier');
        $this->postJson("/ecommerce/admin/orders/{$fine->id}/cancel", [])->assertStatus(422);
        $this->postJson("/ecommerce/admin/orders/{$fine->id}/cancel", ['reason' => 'Fraud check'])->assertOk()->assertJsonPath('status', 'cancelled');
        $this->postJson("/ecommerce/admin/orders/{$fine->id}/cancel", ['reason' => 'again'])->assertStatus(409);
    }

    /** Real JSON for the two Flutter apps' contract tests (only when ECOMMERCE_DUMP_FIXTURES is set). */
    public function test_dump_courier_fixtures(): void
    {
        $dir = getenv('ECOMMERCE_DUMP_FIXTURES');
        if (! $dir) {
            $this->markTestSkipped('Set ECOMMERCE_DUMP_FIXTURES=<dir> to write fixtures.');
        }
        @mkdir($dir, 0777, true);
        $dump = fn (string $name, $json) => file_put_contents(rtrim($dir, '/')."/{$name}.json", json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        \Modules\Ecommerce\Models\EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $this->seller->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        $seller = \App\Models\User::query()->findOrFail($this->seller->user_id);

        $sub = $this->packed('cod');
        \Laravel\Sanctum\Sanctum::actingAs($seller);
        $dump('order_awaiting_courier', $this->getJson("/api/v1/ecommerce/store/orders/{$sub->id}")->assertOk()->json());
        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub, $driver);
        $dump('order_out_for_delivery', $this->getJson("/api/v1/ecommerce/store/orders/{$sub->id}")->assertOk()->json());
        \Laravel\Sanctum\Sanctum::actingAs($this->user);
        $dump('customer_order_out_for_delivery', $this->getJson('/api/v1/ecommerce/orders/'.$sub->ecommerce_order_id)->assertOk()->json());

        $stuck = $this->packed('wallet');
        $this->expireTheOffer($stuck);
        $dump('customer_order_courier_unavailable', $this->getJson('/api/v1/ecommerce/orders/'.$stuck->ecommerce_order_id)->assertOk()->json());
        $failed = $this->packed('cod');
        $this->failDelivery($failed, 'recipient_unavailable');
        $dump('customer_order_delivery_failed', $this->getJson('/api/v1/ecommerce/orders/'.$failed->ecommerce_order_id)->assertOk()->json());
        $this->assertTrue(true);
    }

    public function test_the_driver_api_asks_for_proof_at_a_marketplace_pickup_and_at_no_other(): void
    {
        $sub = $this->packed('cod');
        $job = $this->courierJob($sub);
        $pickup = \Modules\Courier\Support\CourierJobPresenter::stop($job->stops->firstWhere('type', 'pickup'), $job);
        $drop = \Modules\Courier\Support\CourierJobPresenter::stop($job->stops->firstWhere('type', 'dropoff'), $job);

        $this->assertTrue($pickup['required_proof']['otp'], 'the seller\'s pickup code is asked for');
        $this->assertTrue($drop['required_proof']['otp']);

        // An ordinary parcel pickup (no handover code on the stop) still asks for nothing.
        $plain = $job->stops->firstWhere('type', 'pickup')->replicate();
        $plain->pod_requirements = null;
        $this->assertNull(\Modules\Courier\Support\CourierJobPresenter::stop($plain, $job)['required_proof']);
    }
}
