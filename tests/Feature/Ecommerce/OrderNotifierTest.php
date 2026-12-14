<?php

namespace Tests\Feature\Ecommerce;

use Tests\Feature\Ecommerce\Concerns\RecordsFirebase;
use App\Jobs\Notifications\SendPushNotification;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Kreait\Firebase\Contract\Database;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceCartService;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceCheckoutService;
use Modules\Ecommerce\Services\EcommerceOrderService;

/**
 * Seller realtime feed (Firebase paths) and push notifications for order events, with a recording
 * stand-in for Firebase and the push queue.
 */
class OrderNotifierTest extends EcommerceTestCase
{
    use RecordsFirebase;

    private User $user;

    private $s1;

    private EcommerceOrderService $orders;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fakeZones();
        $this->fakeShipping([]);
        Setting::query()->updateOrCreate(['name' => 'ecommerce-addon'], ['value' => '1']);
        $this->recordFirebase();

        $this->user = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara', 'mobile' => '9990001', 'fcm_token' => 'customer-token']));
        $this->orders = app(EcommerceOrderService::class);

        $cat = $this->makeCategory('Fashion', ['commission_percent' => 10]);
        $this->s1 = $this->makeSeller('One', self::ZONE_A, ['latitude' => 10.5, 'longitude' => 77.5, 'handling_fee' => 5]);
        DB::table('users')->where('id', $this->s1->user_id)->update(['fcm_token' => 'seller-token']);
        $this->liveProduct($this->s1, $cat->id, 'Tee', 100, ['M' => 10]);
    }

    private function placeOrder(string $method = 'cod'): EcommerceOrder
    {
        if ($method === 'wallet' && ! DB::table('user_wallet')->exists()) {
            DB::table('user_wallet')->insert(['id' => (string) \Illuminate\Support\Str::uuid(), 'user_id' => $this->user->id, 'amount_balance' => 1000, 'amount_added' => 1000, 'amount_spent' => 0]);
        }
        $v = EcommerceProductVariant::query()->firstOrFail();
        app(EcommerceCartService::class)->addItem($this->user, $v->id, 2, self::ZONE_A);
        $quote = app(EcommerceCheckoutQuoteService::class)->build($this->user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);

        return app(EcommerceCheckoutService::class)->place($this->user, [
            'client_token' => 'tok-'.bin2hex(random_bytes(6)), 'quote_token' => $quote['quote_token'], 'payment_method' => $method,
            'address' => '12 MG Road', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];
    }

    private function pushCount(string $token): int
    {
        return count(Bus::dispatched(SendPushNotification::class)->filter(function ($job) use ($token) {
            return (new \ReflectionClass($job))->getProperty('user')->getValue($job)->fcm_token === $token;
        }));
    }

    public function test_a_new_order_publishes_a_snapshot_a_feed_entry_stats_and_a_push_without_the_phone(): void
    {
        $order = $this->placeOrder();
        $sub = $order->subOrders[0];
        $path = "ecommerce-store-orders/{$this->s1->id}/{$sub->id}";

        $snap = $this->tree[$path];
        $this->assertSame('placed', $snap['status']);
        $this->assertSame('new_order', $snap['event_type']);
        $this->assertSame(245.0, $snap['total_price']);
        $this->assertSame('Cara', $snap['customer_name']);
        $this->assertSame(2, $snap['items_count']);
        $this->assertNotNull($snap['confirm_by']);
        $this->assertStringNotContainsString('9990001', json_encode($snap), 'no phone number in the feed');
        $this->assertStringNotContainsString('MG Road', json_encode($snap), 'no address in the feed');

        $feed = collect($this->tree)->filter(fn ($v, $k) => str_starts_with($k, "ecommerce-store-notifications/{$this->s1->id}/") && $v)->first();
        $this->assertSame('new_order', $feed['type']);
        $this->assertSame($sub->id, $feed['order_id']);

        $this->assertSame(['new_orders' => 1, 'to_pack' => 0], array_diff_key($this->tree["ecommerce-store-stats/{$this->s1->id}"], ['updated_at' => 1]));
        $this->assertSame(1, $this->pushCount('seller-token'));
        $this->assertSame(0, $this->pushCount('customer-token'), 'the buyer is not pushed about their own order');
    }

    public function test_confirm_updates_the_snapshot_and_pings_only_the_customer(): void
    {
        $sub = $this->placeOrder()->subOrders[0];
        $sellerBefore = $this->pushCount('seller-token');

        $this->orders->confirm($sub->id, $this->s1->id);

        $this->assertSame('seller_confirmed', $this->tree["ecommerce-store-orders/{$this->s1->id}/{$sub->id}"]['status']);
        $this->assertNull($this->tree["ecommerce-store-orders/{$this->s1->id}/{$sub->id}"]['confirm_by']);
        $this->assertSame(['new_orders' => 0, 'to_pack' => 1], array_diff_key($this->tree["ecommerce-store-stats/{$this->s1->id}"], ['updated_at' => 1]));
        $this->assertSame($sellerBefore, $this->pushCount('seller-token'), 'the seller is not pushed about their own action');
        $this->assertSame(1, $this->pushCount('customer-token'));
    }

    public function test_pack_removes_the_snapshot_and_pings_the_customer(): void
    {
        $sub = $this->placeOrder()->subOrders[0];
        $this->orders->confirm($sub->id, $this->s1->id);
        $this->orders->pack($sub->id, $this->s1->id);

        $this->assertNull($this->tree["ecommerce-store-orders/{$this->s1->id}/{$sub->id}"]);
        $this->assertSame(2, $this->pushCount('customer-token'), 'confirmed + packed');
    }

    public function test_a_customer_cancel_alerts_the_seller_not_the_customer(): void
    {
        $sub = $this->placeOrder()->subOrders[0];
        $sellerBefore = $this->pushCount('seller-token');

        $this->orders->cancelByCustomer($sub->id, $this->user);

        $this->assertNull($this->tree["ecommerce-store-orders/{$this->s1->id}/{$sub->id}"]);
        $this->assertSame($sellerBefore + 1, $this->pushCount('seller-token'));
        $this->assertSame(0, $this->pushCount('customer-token'));
        $types = collect($this->tree)->filter(fn ($v, $k) => str_starts_with($k, 'ecommerce-store-notifications/') && $v)->pluck('type');
        $this->assertTrue($types->contains('cancelled'));
    }

    private function lastPushBody(string $token): string
    {
        $job = Bus::dispatched(SendPushNotification::class)->filter(
            fn ($j) => (new \ReflectionClass($j))->getProperty('user')->getValue($j)->fcm_token === $token
        )->last();

        return (new \ReflectionClass($job))->getProperty('body')->getValue($job);
    }

    public function test_a_rejection_tells_the_customer_about_the_refund(): void
    {
        $sub = $this->placeOrder('wallet')->subOrders[0];

        $this->orders->reject($sub->id, $this->s1->id, 'No stock');

        $this->assertStringContainsString('refunded to your wallet', $this->lastPushBody('customer-token'));
        $this->assertNull($this->tree["ecommerce-store-orders/{$this->s1->id}/{$sub->id}"]);
    }

    public function test_a_cash_rejection_does_not_mention_a_refund(): void
    {
        $sub = $this->placeOrder('cod')->subOrders[0];

        $this->orders->reject($sub->id, $this->s1->id, 'No stock');

        $this->assertStringNotContainsString('refund', $this->lastPushBody('customer-token'));
    }

    public function test_expiry_alerts_both_sides(): void
    {
        $sub = $this->placeOrder()->subOrders[0];
        $sub->update(['seller_confirm_by' => now()->subMinute()]);
        $seller = $this->pushCount('seller-token');
        $customer = $this->pushCount('customer-token');

        $this->orders->expireOverdue();

        $this->assertSame($seller + 1, $this->pushCount('seller-token'));
        $this->assertSame($customer + 1, $this->pushCount('customer-token'));
        $this->assertNull($this->tree["ecommerce-store-orders/{$this->s1->id}/{$sub->id}"]);
    }

    public function test_a_firebase_outage_never_breaks_order_actions(): void
    {
        $this->firebaseDown = true;

        $sub = $this->placeOrder('wallet')->subOrders[0];
        $this->assertSame('placed', $sub->fresh()->status->value);

        $this->orders->confirm($sub->id, $this->s1->id);
        $this->orders->reject($sub->id, $this->s1->id, 'x');
        $this->assertSame('seller_rejected', $sub->fresh()->status->value);
        $this->assertSame(245.0, $sub->fresh()->refunded_amount);
    }

    public function test_the_seller_feed_can_be_switched_off_but_customers_still_hear(): void
    {
        Setting::query()->updateOrCreate(['name' => 'ecommerce_store_notifications_enabled'], ['value' => '0']);
        $sub = $this->placeOrder()->subOrders[0];
        $this->assertSame([], array_filter(array_keys($this->tree), fn ($p) => str_starts_with($p, 'ecommerce-store-')), 'nothing written to the seller feed');
        $this->assertNotEmpty(array_filter(array_keys($this->tree), fn ($p) => str_starts_with($p, 'ecommerce-customer-orders/')), 'the customer feed is independent of that setting');

        $this->orders->confirm($sub->id, $this->s1->id);
        $this->assertSame(1, $this->pushCount('customer-token'));
    }

    public function test_a_replayed_checkout_does_not_notify_again(): void
    {
        $v = EcommerceProductVariant::query()->firstOrFail();
        app(EcommerceCartService::class)->addItem($this->user, $v->id, 1, self::ZONE_A);
        $quote = app(EcommerceCheckoutQuoteService::class)->build($this->user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);
        $input = ['client_token' => 'same-token-1', 'quote_token' => $quote['quote_token'], 'payment_method' => 'cod', 'address' => 'x', 'lat' => 12.97, 'lng' => 77.59];

        app(EcommerceCheckoutService::class)->place($this->user, $input, self::ZONE_A);
        app(EcommerceCheckoutService::class)->place($this->user, $input, self::ZONE_A);

        $this->assertSame(1, $this->pushCount('seller-token'));
    }
}
