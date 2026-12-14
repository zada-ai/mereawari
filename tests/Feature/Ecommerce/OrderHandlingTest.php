<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Services\EcommerceCartService;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceCheckoutService;
use Modules\Ecommerce\Services\EcommerceOrderService;
use Modules\Ecommerce\Services\EcommerceRefundService;

/**
 * Seller confirm / reject / pack, customer cancel, the expiry sweep and wallet refunds.
 * Order of sellers in every order: $s1 ("One", Tee 100 x2 = 200 + 5 handling + 40 shipping = 245) then
 * $s2 ("Two", Mug 50 + 40 shipping = 90); grand total 335.
 */
class OrderHandlingTest extends EcommerceTestCase
{
    private User $user;

    private $s1;

    private $s2;


    private EcommerceOrderService $orders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeZones();
        $this->fakeShipping([]);
        Setting::query()->updateOrCreate(['name' => 'ecommerce-addon'], ['value' => '1']);

        $this->user = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara', 'mobile' => '9990001']));
        $this->orders = app(EcommerceOrderService::class);

        $cat = $this->makeCategory('Fashion', ['commission_percent' => 10]);
        $this->s1 = $this->makeSeller('One', self::ZONE_A, ['latitude' => 10.5, 'longitude' => 77.5, 'handling_fee' => 5]);
        $this->s2 = $this->makeSeller('Two', self::ZONE_A, ['latitude' => 11.5, 'longitude' => 77.6]);
        $this->liveProduct($this->s1, $cat->id, 'Tee', 100, ['M' => 10]);
        $this->liveProduct($this->s2, $cat->id, 'Mug', 50, ['One' => 10]);
    }

    private function variantOf(string $name): EcommerceProductVariant
    {
        return EcommerceProductVariant::query()->whereHas('product', fn ($q) => $q->where('name', $name))->firstOrFail();
    }

    private function thrown(callable $fn): \Throwable
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            return $e;
        }
        $this->fail('Expected an exception.');
    }

    private function wallet(): float
    {
        return (float) DB::table('user_wallet')->where('user_id', $this->user->id)->value('amount_balance');
    }

    /** Place the standard two-seller order. */
    private function placeOrder(string $method = 'wallet', ?User $as = null): EcommerceOrder
    {
        $user = $as ?? $this->user;
        $carts = app(EcommerceCartService::class);
        $carts->addItem($user, $this->variantOf('Tee')->id, 2, self::ZONE_A);
        $carts->addItem($user, $this->variantOf('Mug')->id, 1, self::ZONE_A);
        if ($method === 'wallet' && ! DB::table('user_wallet')->where('user_id', $user->id)->exists()) {
            DB::table('user_wallet')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $user->id, 'amount_balance' => 1000, 'amount_added' => 1000, 'amount_spent' => 0]);
        }
        $quote = app(EcommerceCheckoutQuoteService::class)->build($user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);

        return app(EcommerceCheckoutService::class)->place($user, [
            'client_token' => 'tok-'.bin2hex(random_bytes(6)), 'quote_token' => $quote['quote_token'], 'payment_method' => $method,
            'address' => '12 MG Road', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];
    }

    // -------------------------------------------------------- confirm / pack

    public function test_confirm_then_pack_moves_stock_off_the_shelf(): void
    {
        $order = $this->placeOrder();
        [$a] = $order->subOrders;

        $confirmed = $this->orders->confirm($a->id, $this->s1->id);
        $this->assertSame('seller_confirmed', $confirmed->status->value);
        $this->assertNull($confirmed->seller_confirm_by);

        $tee = $this->variantOf('Tee');
        $this->assertSame([10, 2], [$tee->stock_qty, $tee->reserved_qty]);

        $packed = $this->orders->pack($a->id, $this->s1->id);
        $this->assertSame('packed', $packed->status->value);
        $this->assertNotNull($packed->packed_at);
        $tee = $tee->fresh();
        $this->assertSame([8, 0], [$tee->stock_qty, $tee->reserved_qty], 'reservation consumed with the stock');
        $this->assertSame(1, $this->variantOf('Mug')->fresh()->reserved_qty, 'other seller untouched');
    }

    public function test_transitions_must_follow_the_order(): void
    {
        [$a] = $this->placeOrder()->subOrders;

        $this->assertSame('invalid_state', $this->thrown(fn () => $this->orders->pack($a->id, $this->s1->id))->errorCode, 'cannot pack before confirming');
        $this->orders->confirm($a->id, $this->s1->id);
        $this->assertSame('invalid_state', $this->thrown(fn () => $this->orders->confirm($a->id, $this->s1->id))->errorCode, 'no double confirm');
        $this->orders->pack($a->id, $this->s1->id);
        $this->assertSame('invalid_state', $this->thrown(fn () => $this->orders->reject($a->id, $this->s1->id, 'late'))->errorCode, 'packed cannot be rejected');
        $this->assertSame('invalid_state', $this->thrown(fn () => $this->orders->pack($a->id, $this->s1->id))->errorCode, 'no double pack');
        $this->assertSame(8, $this->variantOf('Tee')->fresh()->stock_qty, 'stock taken once');
    }

    public function test_a_seller_cannot_touch_another_sellers_sub_order(): void
    {
        [$a] = $this->placeOrder()->subOrders;

        $e = $this->thrown(fn () => $this->orders->confirm($a->id, $this->s2->id));
        $this->assertSame(404, $e->httpStatus);
        $this->assertSame('placed', $a->fresh()->status->value);
    }

    public function test_confirming_after_the_deadline_is_refused(): void
    {
        [$a] = $this->placeOrder()->subOrders;
        $a->update(['seller_confirm_by' => now()->subMinute()]);

        $this->assertSame('confirm_window_passed', $this->thrown(fn () => $this->orders->confirm($a->id, $this->s1->id))->errorCode);
    }

    // ------------------------------------------------------------- rejecting

    public function test_rejecting_refunds_only_that_sellers_share_and_releases_its_stock(): void
    {
        $order = $this->placeOrder();   // wallet 1000 -> 665
        $this->assertEquals(665.0, $this->wallet());
        [$a, $b] = $order->subOrders;

        $rejected = $this->orders->reject($a->id, $this->s1->id, 'Out of material');

        $this->assertSame('seller_rejected', $rejected->status->value);
        $this->assertSame('Out of material', $rejected->cancel_reason);
        $this->assertSame('seller', $rejected->cancelled_by);
        $this->assertEquals(665.0 + 245.0, $this->wallet());
        $this->assertSame(245.0, $rejected->refunded_amount);
        $this->assertSame(245.0, $order->fresh()->refunded_total);
        $this->assertSame(0, $this->variantOf('Tee')->fresh()->reserved_qty);
        $this->assertSame('placed', $b->fresh()->status->value, 'the other seller keeps going');
        $this->assertSame(1, $this->variantOf('Mug')->fresh()->reserved_qty);
    }

    public function test_a_refund_can_only_happen_once(): void
    {
        $order = $this->placeOrder();
        [$a] = $order->subOrders;
        $this->orders->reject($a->id, $this->s1->id, 'No stock');

        $again = app(EcommerceRefundService::class)->refundSubOrder($a->fresh(), $order->fresh());

        $this->assertSame(0.0, $again);
        $this->assertEquals(910.0, $this->wallet());
        $this->assertSame(1, DB::table('user_wallet_history')->where('remarks', 'ecommerce_order_refund')->count());
        $this->assertSame('invalid_state', $this->thrown(fn () => $this->orders->reject($a->id, $this->s1->id, 'again'))->errorCode);
    }

    public function test_rejecting_a_cash_order_refunds_nothing(): void
    {
        $order = $this->placeOrder('cod');
        [$a] = $order->subOrders;

        $sub = $this->orders->reject($a->id, $this->s1->id, 'No stock');

        $this->assertSame('seller_rejected', $sub->status->value);
        $this->assertSame(0.0, $sub->refunded_amount);
        $this->assertSame(0, DB::table('user_wallet_history')->count());
        $this->assertSame(0, $this->variantOf('Tee')->fresh()->reserved_qty);
    }

    public function test_a_confirmed_order_can_still_be_rejected(): void
    {
        [$a] = $this->placeOrder()->subOrders;
        $this->orders->confirm($a->id, $this->s1->id);

        $this->assertSame('seller_rejected', $this->orders->reject($a->id, $this->s1->id, 'Damaged')->status->value);
        $this->assertSame(0, $this->variantOf('Tee')->fresh()->reserved_qty);
    }

    // --------------------------------------------------------- customer cancel

    public function test_customer_cancels_one_seller_before_packing(): void
    {
        $order = $this->placeOrder();
        [$a, $b] = $order->subOrders;
        $this->orders->confirm($b->id, $this->s2->id);

        $cancelled = $this->orders->cancelByCustomer($b->id, $this->user, 'Changed my mind');

        $this->assertSame('cancelled', $cancelled->status->value);
        $this->assertSame('customer', $cancelled->cancelled_by);
        $this->assertEquals(665.0 + 90.0, $this->wallet());
        $this->assertSame(0, $this->variantOf('Mug')->fresh()->reserved_qty);
        $this->assertSame('placed', $a->fresh()->status->value);
    }

    public function test_customer_cannot_cancel_after_packing_when_the_policy_says_so_or_someone_elses_order(): void
    {
        DB::table('ecommerce_cancellation_policies')->update(['allow_until_picked_up' => false]);   // the default policy lets them, for a fee
        [$a] = $this->placeOrder()->subOrders;
        $this->orders->confirm($a->id, $this->s1->id);
        $this->orders->pack($a->id, $this->s1->id);

        $this->assertSame('cannot_cancel', $this->thrown(fn () => $this->orders->cancelByCustomer($a->id, $this->user))->errorCode);

        $other = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve']));
        $this->assertSame(404, $this->thrown(fn () => $this->orders->cancelByCustomer($a->id, $other))->httpStatus);
    }

    // ------------------------------------------------------------------ expiry

    public function test_the_sweep_expires_only_overdue_unconfirmed_sub_orders(): void
    {
        $order = $this->placeOrder();
        [$a, $b] = $order->subOrders;
        $a->update(['seller_confirm_by' => now()->subMinute()]);   // overdue, untouched by seller
        $b->update(['seller_confirm_by' => now()->addHour()]);     // still has time

        $this->assertSame(1, $this->orders->expireOverdue());

        $a = $a->fresh();
        $this->assertSame('expired', $a->status->value);
        $this->assertSame('system', $a->cancelled_by);
        $this->assertEquals(665.0 + 245.0, $this->wallet());
        $this->assertSame(0, $this->variantOf('Tee')->fresh()->reserved_qty);
        $this->assertSame('placed', $b->fresh()->status->value);
        $this->assertSame(0, $this->orders->expireOverdue(), 'sweeping again changes nothing');
        $this->assertEquals(910.0, $this->wallet());
    }

    public function test_a_confirmed_order_is_never_expired(): void
    {
        [$a] = $this->placeOrder()->subOrders;
        $this->orders->confirm($a->id, $this->s1->id);
        DB::table('ecommerce_sub_orders')->where('id', $a->id)->update(['seller_confirm_by' => now()->subDay()]);   // stale value must not matter

        $this->assertSame(0, $this->orders->expireOverdue());
        $this->assertSame('seller_confirmed', $a->fresh()->status->value);
    }

    public function test_the_command_runs_the_sweep(): void
    {
        [$a] = $this->placeOrder('cod')->subOrders;
        $a->update(['seller_confirm_by' => now()->subMinute()]);

        $this->artisan('ecommerce:expire-unconfirmed')->expectsOutputToContain('Expired 1')->assertSuccessful();
        $this->assertSame('expired', $a->fresh()->status->value);
    }

    // --------------------------------------------------------------------- API

    private function sellerLogin($store): void
    {
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $store->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        Sanctum::actingAs(User::query()->findOrFail($store->user_id));
    }

    public function test_seller_api_lists_by_tab_and_gates_the_address_until_confirmed(): void
    {
        $this->placeOrder();
        $this->sellerLogin($this->s1);

        $new = $this->getJson('/api/v1/ecommerce/store/orders?tab=new')->assertOk()->json();
        $this->assertSame(['new' => 1, 'to_pack' => 0, 'packed' => 0, 'history' => 0], $new['meta']['counts']);
        $row = $new['data'][0];
        $this->assertSame('Cara', $row['customer_name']);
        $this->assertNull($row['delivery_address'], 'not shown before the seller accepts');
        $this->assertArrayNotHasKey('contact_phone', $row);
        $this->assertTrue($row['can_confirm']);
        $this->assertEquals(185.0, $row['seller_net']);

        $this->postJson("/api/v1/ecommerce/store/orders/{$row['id']}/confirm")->assertOk()
            ->assertJsonPath('data.status', 'seller_confirmed')->assertJsonPath('data.delivery_address', '12 MG Road');
        $this->getJson('/api/v1/ecommerce/store/orders?tab=to_pack')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson("/api/v1/ecommerce/store/orders/{$row['id']}/pack")->assertOk()->assertJsonPath('data.status', 'packed');
        $this->postJson("/api/v1/ecommerce/store/orders/{$row['id']}/pack")->assertStatus(409)->assertJsonPath('error_code', 'invalid_state');
        $this->getJson('/api/v1/ecommerce/store/orders?tab=packed')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/ecommerce/store/orders?tab=bogus')->assertStatus(422);
    }

    public function test_seller_api_reject_needs_a_reason_and_other_sellers_get_404(): void
    {
        [$a] = $this->placeOrder()->subOrders;

        $this->sellerLogin($this->s2);
        $this->getJson("/api/v1/ecommerce/store/orders/{$a->id}")->assertNotFound();
        $this->postJson("/api/v1/ecommerce/store/orders/{$a->id}/confirm")->assertNotFound();

        $this->sellerLogin($this->s1);
        $this->postJson("/api/v1/ecommerce/store/orders/{$a->id}/reject", [])->assertStatus(422);
        $this->postJson("/api/v1/ecommerce/store/orders/{$a->id}/reject", ['reason' => 'No stock'])->assertOk()
            ->assertJsonPath('data.status', 'seller_rejected')->assertJsonPath('data.cancel_reason', 'No stock');
        $this->getJson('/api/v1/ecommerce/store/orders?tab=history')->assertOk()->assertJsonCount(1, 'data');
    }

    public function test_customer_api_history_detail_timeline_and_cancel(): void
    {
        $order = $this->placeOrder();
        [$a] = $order->subOrders;
        Sanctum::actingAs($this->user);

        $this->getJson('/api/v1/ecommerce/orders')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $order->id);
        $this->getJson("/api/v1/ecommerce/orders/{$order->id}")->assertOk()
            ->assertJsonPath('data.grand_total', 335)->assertJsonCount(2, 'data.timeline');

        $this->postJson("/api/v1/ecommerce/orders/{$order->id}/sub-orders/{$a->id}/cancel", ['reason' => 'Oops'])->assertOk()
            ->assertJsonPath('data.refunded_total', 245)->assertJsonPath('data.sub_orders.0.status', 'cancelled');
        $this->postJson("/api/v1/ecommerce/orders/{$order->id}/sub-orders/{$a->id}/cancel")->assertStatus(409)->assertJsonPath('error_code', 'cannot_cancel');

        $other = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve']));
        Sanctum::actingAs($other);
        $this->getJson("/api/v1/ecommerce/orders/{$order->id}")->assertNotFound();
        $this->getJson('/api/v1/ecommerce/orders')->assertOk()->assertJsonCount(0, 'data');

        $dir = getenv('ECOMMERCE_DUMP_FIXTURES');
        if ($dir) {
            @mkdir($dir, 0777, true);
            Sanctum::actingAs($this->user);
            file_put_contents(rtrim($dir, '/').'/customer_order_detail.json', json_encode($this->getJson("/api/v1/ecommerce/orders/{$order->id}")->json(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        }
    }

    /** Real seller-order JSON for the store app's contract tests (only when ECOMMERCE_DUMP_FIXTURES is set). */
    public function test_dump_seller_order_fixtures(): void
    {
        $dir = getenv('ECOMMERCE_DUMP_FIXTURES');
        if (! $dir) {
            $this->markTestSkipped('Set ECOMMERCE_DUMP_FIXTURES=<dir> to write fixtures.');
        }
        @mkdir($dir, 0777, true);
        $dump = fn (string $name, $json) => file_put_contents(rtrim($dir, '/')."/{$name}.json", json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));

        $first = $this->placeOrder('wallet');
        $second = $this->placeOrder('cod');
        $this->sellerLogin($this->s1);

        $dump('orders_new', $this->getJson('/api/v1/ecommerce/store/orders?tab=new')->assertOk()->json());
        $id = $first->subOrders[0]->id;
        $dump('order_confirmed', $this->postJson("/api/v1/ecommerce/store/orders/{$id}/confirm")->assertOk()->json());
        $dump('orders_to_pack', $this->getJson('/api/v1/ecommerce/store/orders?tab=to_pack')->assertOk()->json());
        $dump('order_detail', $this->getJson("/api/v1/ecommerce/store/orders/{$id}")->assertOk()->json());
        $dump('order_conflict', $this->postJson("/api/v1/ecommerce/store/orders/{$id}/confirm")->assertStatus(409)->json());
        $dump('order_packed', $this->postJson("/api/v1/ecommerce/store/orders/{$id}/pack")->assertOk()->json());
        $dump('order_rejected', $this->postJson('/api/v1/ecommerce/store/orders/'.$second->subOrders[0]->id.'/reject', ['reason' => 'Out of stock'])->assertOk()->json());
        $dump('orders_history', $this->getJson('/api/v1/ecommerce/store/orders?tab=history')->assertOk()->json());
        $dump('orders_empty', $this->getJson('/api/v1/ecommerce/store/orders?tab=new')->assertOk()->json());
        $dump('firebase_token_unavailable', ['success' => false, 'message' => 'Unable to create Firebase session for realtime orders.']);
        $dump('dashboard_with_orders', $this->getJson('/api/v1/ecommerce/store/dashboard/stats')->assertOk()->json());
    }
}
