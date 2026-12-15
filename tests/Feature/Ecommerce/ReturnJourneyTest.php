<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Ecommerce\Models\EcommerceReturnRequest;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Services\EcommerceReturnCourierService;

/**
 * A return end to end: the customer asks, a Courier job collects the goods (customer code, then seller code), the
 * seller inspects, the money moves. Plus the failure branches and the two apps' APIs.
 */
class ReturnJourneyTest extends EcommerceReturnTestCase
{
    private function stops(): CourierStopService
    {
        return app(CourierStopService::class);
    }

    private function courier(): EcommerceReturnCourierService
    {
        return app(EcommerceReturnCourierService::class);
    }

    private function job(EcommerceReturnRequest $r): CourierOrder
    {
        return CourierOrder::query()->with(['stops', 'driver'])->findOrFail($r->fresh()->courier_order_id);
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

    private function claim(EcommerceReturnRequest $r, $driver = null)
    {
        $driver ??= $this->makeDriver(['name' => 'Meena']);
        app(CourierPoolService::class)->claim($driver, $this->job($r)->id);

        return $driver;
    }

    private function collect(EcommerceReturnRequest $r, $driver): void
    {
        $pickup = $this->job($r)->stops->firstWhere('type', 'pickup');
        $this->stops()->arrive($driver, $pickup->id, (float) $pickup->latitude, (float) $pickup->longitude, 5.0);
        $this->stops()->complete($driver, $pickup->id, [['type' => 'otp', 'value' => $r->fresh()->pickup_code]]);
    }

    private function handBack(EcommerceReturnRequest $r, $driver): void
    {
        $drop = $this->job($r)->stops->firstWhere('type', 'dropoff');
        $this->stops()->arrive($driver, $drop->id, (float) $drop->latitude, (float) $drop->longitude, 5.0);
        $this->stops()->complete($driver, $drop->id, [['type' => 'otp', 'value' => $r->fresh()->receive_code]]);
    }

    private function approvedReturn(string $method = 'wallet', string $reason = 'defective', ?array $lines = null): EcommerceReturnRequest
    {
        $sub = $this->delivered($method);

        return $this->returns()->request($this->user, $sub->id, $lines ?? $this->lines(1), $reason, null, ['p.jpg'])['return'];
    }

    // -------------------------------------------------------------- the pickup job

    public function test_approval_creates_one_platform_funded_pickup_job_with_both_codes(): void
    {
        $r = $this->approvedReturn();
        $job = $this->job($r);
        $sub = $r->subOrder;

        $this->assertSame('approved', $r->fresh()->status->value);
        $this->assertSame('ecommerce_return', $job->source_type);
        $this->assertSame((string) $r->id, $job->source_id);
        $this->assertSame('pickup', $job->leg);
        $this->assertSame('platform_funded', $job->payment_method);
        $this->assertSame('pooled', $job->status);
        $this->assertEquals($sub->courier_driver_amount, (float) $job->driver_amount);
        $this->assertEquals($sub->courier_total_price, (float) $job->total_price);

        [$pickup, $drop] = [$job->stops[0], $job->stops[1]];
        $this->assertSame($r->pickup_code, $pickup->otp);
        $this->assertSame($r->receive_code, $drop->otp);
        $this->assertSame('12 MG Road', $pickup->address);
        $this->assertEquals(0.0, (float) $drop->cod_amount);

        $this->courier()->handoff($r->id);
        $this->assertSame(1, CourierOrder::query()->where('source_type', 'ecommerce_return')->count(), 'handing over twice makes one job');
    }

    public function test_the_journey_collect_with_the_customers_code_then_hand_back_with_the_sellers(): void
    {
        $r = $this->approvedReturn();
        $driver = $this->claim($r);
        $this->assertSame('pickup_scheduled', $r->fresh()->status->value);
        $this->assertSame('Meena', $r->fresh()->driver_name);

        $pickup = $this->job($r)->stops->firstWhere('type', 'pickup');
        $this->stops()->arrive($driver, $pickup->id, (float) $pickup->latitude, (float) $pickup->longitude, 5.0);
        $this->assertSame('invalid_otp', $this->thrownCode(fn () => $this->stops()->complete($driver, $pickup->id, [['type' => 'otp', 'value' => '0000x']])));
        $this->assertSame('pickup_scheduled', $r->fresh()->status->value);
        $this->stops()->complete($driver, $pickup->id, [['type' => 'otp', 'value' => $r->fresh()->pickup_code]]);
        $this->assertSame('picked_up', $r->fresh()->status->value);

        $drop = $this->job($r)->stops->firstWhere('type', 'dropoff');
        $this->stops()->arrive($driver, $drop->id, (float) $drop->latitude, (float) $drop->longitude, 5.0);
        $this->assertSame('invalid_otp', $this->thrownCode(fn () => $this->stops()->complete($driver, $drop->id, [['type' => 'otp', 'value' => $r->fresh()->pickup_code === $r->fresh()->receive_code ? 'x' : $r->fresh()->pickup_code]])));
        $this->stops()->complete($driver, $drop->id, [['type' => 'otp', 'value' => $r->fresh()->receive_code]]);

        $fresh = $r->fresh();
        $this->assertSame('received', $fresh->status->value);
        $this->assertNotNull($fresh->received_at);
        $this->assertNotNull($fresh->auto_release_at);
        $this->assertSame(0.0, (float) DB::table('user_wallet_history')->where('remarks', 'ecommerce_return_refund')->count(), 'no money moves until the seller has looked');
    }

    public function test_the_driver_is_paid_once_with_no_cash_involved_and_the_seller_then_releases_the_refund(): void
    {
        $r = $this->approvedReturn('cod');
        $driver = $this->claim($r);
        $this->collect($r, $driver);
        $this->handBack($r, $driver);

        $job = $this->job($r);
        $this->assertSame('completed', $job->status);
        $this->assertSame(1, DB::table('driver_wallet_history')->where('transaction_id', $job->id)->count());
        $this->assertSame(0, DB::table('driver_cash_ledger')->where('courier_order_id', $job->id)->count(), 'a return collects no cash');

        $this->returns()->sellerAccept($r->id, $this->seller->id, true);
        $this->assertSame('refunded', $r->fresh()->status->value);
        $this->assertEquals($r->fresh()->refund_amount, $this->wallet());
    }

    public function test_a_customer_who_is_not_home_ends_the_return_without_a_refund(): void
    {
        $r = $this->approvedReturn();
        $wallet = $this->wallet();
        $driver = $this->claim($r);
        $pickup = $this->job($r)->stops->firstWhere('type', 'pickup');
        $this->stops()->arrive($driver, $pickup->id, (float) $pickup->latitude, (float) $pickup->longitude, 5.0);
        $this->stops()->fail($driver, $pickup->id, 'recipient_unavailable');

        $this->assertSame('lapsed', $r->fresh()->status->value);
        $this->assertNotNull($r->fresh()->closed_at);
        $this->assertEquals($wallet, $this->wallet(), 'no refund for a return that never left the customer');
        // The units are free again, so the customer can ask once more.
        $again = $this->returns()->request($this->user, $r->ecommerce_sub_order_id, $this->lines(1), 'defective', null, ['p.jpg'])['return'];
        $this->assertSame('approved', $again->status->value);
    }

    public function test_nobody_taking_the_pickup_waits_for_an_admin_retry_or_the_customer(): void
    {
        $r = $this->approvedReturn();
        DB::table('courier_orders')->where('id', $r->fresh()->courier_order_id)->update(['pool_expires_at' => now()->subMinute()]);
        app(CourierPoolService::class)->expireStale();

        $this->assertSame('approved', $r->fresh()->status->value);
        $this->assertNotNull($r->fresh()->pickup_unavailable_at);
        $this->assertStringContainsString('Still finding a courier', collect($this->pushesTo('customer-token'))->last()['title']);

        $this->courier()->retry($r->id);
        $fresh = $r->fresh();
        $this->assertNull($fresh->pickup_unavailable_at);
        $this->assertSame(['pickup', 'pickup_2'], CourierOrder::query()->where('source_type', 'ecommerce_return')->pluck('leg')->sort()->values()->all());
        $this->assertSame('pooled', $this->job($r)->status);
    }

    public function test_a_hand_back_the_seller_cannot_take_goes_to_support(): void
    {
        $r = $this->approvedReturn();
        $driver = $this->claim($r);
        $this->collect($r, $driver);
        $drop = $this->job($r)->stops->firstWhere('type', 'dropoff');
        $this->stops()->arrive($driver, $drop->id, (float) $drop->latitude, (float) $drop->longitude, 5.0);
        $this->stops()->fail($driver, $drop->id, 'recipient_unavailable');

        $this->assertSame('disputed', $r->fresh()->status->value);
        $this->assertSame('system', $r->fresh()->dispute_by);
    }

    public function test_withdrawing_cancels_the_pickup_job(): void
    {
        $r = $this->approvedReturn();
        $jobId = $r->fresh()->courier_order_id;
        $this->returns()->cancel($this->user, $r->id);

        $this->assertSame('cancelled', $r->fresh()->status->value);
        $this->assertSame('cancelled', CourierOrder::query()->find($jobId)->status);
    }

    public function test_the_sweep_repairs_a_missed_event_and_a_missed_handoff(): void
    {
        $r = $this->approvedReturn();
        $driver = $this->makeDriver();
        DB::table('courier_orders')->where('id', $r->fresh()->courier_order_id)->update(['status' => 'assigned', 'claimed_by_driver_id' => $driver->id, 'claimed_at' => now()]);
        $this->assertSame('approved', $r->fresh()->status->value);
        $this->courier()->sweep();
        $this->assertSame('pickup_scheduled', $r->fresh()->status->value);

        $r2 = $this->approvedReturn();
        DB::table('ecommerce_return_requests')->where('id', $r2->id)->update(['courier_order_id' => null, 'updated_at' => now()->subMinutes(5)]);
        CourierOrder::query()->where('source_id', (string) $r2->id)->delete();
        $this->assertSame(1, $this->courier()->sweep()['handed_off']);
        $this->assertNotNull($r2->fresh()->courier_order_id);
    }

    public function test_the_codes_are_pushed_at_the_moment_they_are_needed(): void
    {
        $r = $this->approvedReturn();
        $driver = $this->claim($r);
        $this->assertStringContainsString('Pickup code: '.$r->fresh()->pickup_code, collect($this->pushesTo('customer-token'))->last()['body']);
        $this->collect($r, $driver);
        $this->assertStringContainsString('Receive code: '.$r->fresh()->receive_code, collect($this->pushesTo('seller-token'))->last()['body']);
        $this->handBack($r, $driver);
        $this->assertStringContainsString('Check the goods', collect($this->pushesTo('seller-token'))->last()['body']);
    }

    // ------------------------------------------------------------------ the customer API

    public function test_the_customer_api_options_quote_request_replay_and_detail(): void
    {
        Storage::fake('local');
        $sub = $this->delivered();
        Sanctum::actingAs($this->user);
        $base = "/api/v1/ecommerce/sub-orders/{$sub->id}";

        $opts = $this->getJson("$base/return-options")->assertOk()->json('data');
        $this->assertCount(2, $opts['items']);
        $this->assertTrue($opts['items'][0]['returnable']);
        $this->assertSame(['defective', 'damaged', 'wrong_item', 'not_as_described', 'changed_mind'], array_column($opts['reasons'], 'code'));

        $body = ['reason' => 'changed_mind', 'items' => [['item_id' => $this->teeItem, 'quantity' => 1]]];
        $quote = $this->postJson("$base/returns/quote", $body)->assertOk()->json('data');
        $this->assertSame('customer', $quote['fault']);
        $this->assertTrue($quote['needs_seller_approval']);
        $this->assertSame(0, EcommerceReturnRequest::query()->count());

        $this->postJson("$base/returns", ['reason' => 'defective', 'items' => $body['items']])->assertStatus(422)->assertJsonPath('error_code', 'photos_required');
        $made = $this->post("$base/returns", $body + ['client_token' => 'c1', 'photos' => [UploadedFile::fake()->image('a.jpg')]], ['Accept' => 'application/json'])->assertCreated()->json('data');
        $this->assertSame('requested', $made['status']);
        $this->assertCount(1, $made['photos']);
        $this->assertNull($made['pickup_code'] === null ? null : 'x');
        $this->post("$base/returns", $body + ['client_token' => 'c1'], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('meta.replayed', true)->assertJsonPath('data.id', $made['id']);

        $this->getJson('/api/v1/ecommerce/returns')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson("/api/v1/ecommerce/returns/{$made['id']}")->assertOk()->assertJsonPath('data.refund.total', $quote['refund_amount']);

        $order = $this->getJson('/api/v1/ecommerce/orders/'.$sub->ecommerce_order_id)->json('data.sub_orders.0');
        $this->assertFalse($order['return']['can_return'], 'a return is already open');
        $this->assertSame($made['return_no'], $order['return']['latest']['return_no']);

        $this->postJson("/api/v1/ecommerce/returns/{$made['id']}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $order = $this->getJson('/api/v1/ecommerce/orders/'.$sub->ecommerce_order_id)->json('data.sub_orders.0');
        $this->assertTrue($order['return']['can_return']);
    }

    public function test_another_customer_cannot_see_or_touch_a_return(): void
    {
        $r = $this->approvedReturn();
        $eve = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve', 'mobile' => '5']));
        Sanctum::actingAs($eve);

        $this->getJson("/api/v1/ecommerce/returns/{$r->id}")->assertNotFound();
        $this->postJson("/api/v1/ecommerce/returns/{$r->id}/cancel")->assertNotFound();
        $this->getJson("/api/v1/ecommerce/sub-orders/{$r->ecommerce_sub_order_id}/return-options")->assertNotFound();
        $this->getJson('/api/v1/ecommerce/returns')->assertOk()->assertJsonCount(0, 'data');
    }

    // ------------------------------------------------------------------ the seller API

    public function test_the_seller_api_inbox_answers_and_inspection(): void
    {
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $this->seller->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        $seller = \App\Models\User::query()->findOrFail($this->seller->user_id);

        $sub = $this->delivered();
        $mind = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])['return'];
        Sanctum::actingAs($seller);

        $inbox = $this->getJson('/api/v1/ecommerce/store/returns?tab=action')->assertOk()->json();
        $this->assertSame(['action' => 1, 'in_transit' => 0, 'history' => 0], $inbox['meta']['counts']);
        $row = $inbox['data'][0];
        $this->assertTrue($row['can_approve'] && $row['can_reject']);
        $this->assertNull($row['receive_code']);
        $this->assertArrayNotHasKey('contact_phone', $row);

        $this->postJson("/api/v1/ecommerce/store/returns/{$mind->id}/reject", [])->assertStatus(422);
        $this->postJson("/api/v1/ecommerce/store/returns/{$mind->id}/approve")->assertOk()->assertJsonPath('data.status', 'approved');
        $this->postJson("/api/v1/ecommerce/store/returns/{$mind->id}/approve")->assertStatus(409);

        $driver = $this->claim($mind);
        $this->collect($mind, $driver);
        $transit = $this->getJson('/api/v1/ecommerce/store/returns?tab=in_transit')->json('data.0');
        $this->assertSame($mind->fresh()->receive_code, $transit['receive_code'], 'the seller needs it for the hand-over');
        $this->handBack($mind, $driver);

        $received = $this->getJson("/api/v1/ecommerce/store/returns/{$mind->id}")->assertOk()->json('data');
        $this->assertNull($received['receive_code']);
        $this->assertTrue($received['can_accept']);
        $this->postJson("/api/v1/ecommerce/store/returns/{$mind->id}/accept", [])->assertStatus(422);
        $this->postJson("/api/v1/ecommerce/store/returns/{$mind->id}/accept", ['resellable' => true])->assertOk()->assertJsonPath('data.status', 'refunded');
        $this->assertSame(1, $this->getJson('/api/v1/ecommerce/store/returns?tab=history')->json('meta.counts.history'));
    }

    public function test_one_seller_cannot_see_anothers_returns(): void
    {
        $r = $this->approvedReturn();
        $other = $this->makeSeller('Two', self::ZONE_A);
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $other->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($other->user_id));

        $this->getJson('/api/v1/ecommerce/store/returns?tab=in_transit')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson("/api/v1/ecommerce/store/returns/{$r->id}")->assertNotFound();
        $this->postJson("/api/v1/ecommerce/store/returns/{$r->id}/accept", ['resellable' => true])->assertNotFound();
    }

    /** Real JSON for the two Flutter apps' contract tests (only when ECOMMERCE_DUMP_FIXTURES is set). */
    public function test_dump_return_fixtures(): void
    {
        $dir = getenv('ECOMMERCE_DUMP_FIXTURES');
        if (! $dir) {
            $this->markTestSkipped('Set ECOMMERCE_DUMP_FIXTURES=<dir> to write fixtures.');
        }
        @mkdir($dir, 0777, true);
        $dump = fn (string $name, $json) => file_put_contents(rtrim($dir, '/')."/{$name}.json", json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $this->seller->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        $seller = \App\Models\User::query()->findOrFail($this->seller->user_id);

        $sub = $this->delivered();
        $base = "/api/v1/ecommerce/sub-orders/{$sub->id}";
        Sanctum::actingAs($this->user);
        $dump('customer_order_delivered', $this->getJson('/api/v1/ecommerce/orders/'.$sub->ecommerce_order_id)->assertOk()->json());
        $dump('customer_return_options', $this->getJson("$base/return-options")->assertOk()->json());
        $body = ['reason' => 'changed_mind', 'items' => [['item_id' => $this->teeItem, 'quantity' => 1]]];
        $dump('customer_return_quote', $this->postJson("$base/returns/quote", $body)->assertOk()->json());
        $dump('customer_return_photos_required', $this->postJson("$base/returns", ['reason' => 'defective', 'items' => $body['items']])->assertStatus(422)->json());
        $requested = $this->postJson("$base/returns", $body + ['client_token' => 'fx1'])->assertCreated()->json();
        $dump('customer_return_requested', $requested);
        $id = $requested['data']['id'];
        $dump('customer_returns_list', $this->getJson('/api/v1/ecommerce/returns')->assertOk()->json());

        Sanctum::actingAs($seller);
        $this->app->forgetInstance(\Modules\Ecommerce\Services\StorePortalContext::class);
        $dump('return_requested', $this->getJson("/api/v1/ecommerce/store/returns/{$id}")->assertOk()->json());
        $dump('returns_action', $this->getJson('/api/v1/ecommerce/store/returns?tab=action')->assertOk()->json());
        $dump('return_approved', $this->postJson("/api/v1/ecommerce/store/returns/{$id}/approve")->assertOk()->json());

        $r = EcommerceReturnRequest::query()->findOrFail($id);
        $driver = $this->claim($r);
        $this->collect($r, $driver);
        $dump('return_in_transit', $this->getJson("/api/v1/ecommerce/store/returns/{$id}")->assertOk()->json());
        Sanctum::actingAs($this->user);
        $dump('customer_return_picked_up', $this->getJson("/api/v1/ecommerce/returns/{$id}")->assertOk()->json());
        $this->handBack($r, $driver);
        Sanctum::actingAs($seller);
        $dump('return_received', $this->getJson("/api/v1/ecommerce/store/returns/{$id}")->assertOk()->json());
        $dump('return_problem_validation', $this->postJson("/api/v1/ecommerce/store/returns/{$id}/problem", [])->assertStatus(422)->json());
        $dump('return_refunded', $this->postJson("/api/v1/ecommerce/store/returns/{$id}/accept", ['resellable' => true])->assertOk()->json());
        $dump('return_conflict', $this->postJson("/api/v1/ecommerce/store/returns/{$id}/accept", ['resellable' => true])->assertStatus(409)->json());
        Sanctum::actingAs($this->user);
        $dump('customer_return_refunded', $this->getJson("/api/v1/ecommerce/returns/{$id}")->assertOk()->json());

        // A rejected change of mind, for the appeal states.
        $second = $this->delivered();
        $r2 = $this->returns()->request($this->user, $second->id, $this->linesFor($second, 1), 'changed_mind', null, [])['return'];
        $this->returns()->sellerReject($r2->id, $this->seller->id, 'Item was worn');
        $dump('customer_return_rejected', $this->getJson("/api/v1/ecommerce/returns/{$r2->id}")->assertOk()->json());

        DB::table('ecommerce_seller_ledger')->update(['available_at' => now()->subDay()]);
        Sanctum::actingAs($seller);
        $dump('earnings', $this->getJson('/api/v1/ecommerce/store/earnings')->assertOk()->json());
        $dump('payouts_empty', $this->getJson('/api/v1/ecommerce/store/payouts')->assertOk()->json());
        $this->assertTrue(true);
    }
}
