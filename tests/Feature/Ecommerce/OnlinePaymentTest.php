<?php

namespace Tests\Feature\Ecommerce;

use App\Models\Payment\PaymentRequest;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Kreait\Firebase\Contract\Database;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceRefundRequest;
use Modules\Ecommerce\Services\EcommerceCartService;
use Modules\Ecommerce\Services\EcommerceCheckoutQuoteService;
use Modules\Ecommerce\Services\EcommerceCheckoutService;
use Modules\Ecommerce\Services\EcommerceOrderService;
use Modules\Ecommerce\Services\EcommercePaymentSettlementService;
use Modules\Ecommerce\Services\EcommercePaymentValidator;
use Modules\Ecommerce\Services\EcommerceRefundService;
use Tests\Feature\Ecommerce\Concerns\RecordsFirebase;

/**
 * Online (gateway) orders: held as pending_payment, invisible to sellers until the gateway settles, released
 * by the sweep if never paid, and refunded through queued gateway refunds that an admin completes.
 *
 * Order of sellers in every order: $s1 ("One": Tee 100 x2 + 5 handling + 40 shipping = 245) then
 * $s2 ("Two": Mug 50 + 40 shipping = 90); grand total 335.
 */
class OnlinePaymentTest extends EcommerceTestCase
{
    use RecordsFirebase;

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
        $this->recordFirebase();

        $this->user = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Cara', 'mobile' => '9990001', 'fcm_token' => 'customer-token']));
        $this->orders = app(EcommerceOrderService::class);

        $cat = $this->makeCategory('Fashion', ['commission_percent' => 10]);
        $this->s1 = $this->makeSeller('One', self::ZONE_A, ['latitude' => 10.5, 'longitude' => 77.5, 'handling_fee' => 5]);
        $this->s2 = $this->makeSeller('Two', self::ZONE_A, ['latitude' => 11.5, 'longitude' => 77.6]);
        foreach ([$this->s1, $this->s2] as $s) {
            DB::table('users')->where('id', $s->user_id)->update(['fcm_token' => 'seller-token-'.$s->id]);
        }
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

    private function placeOnline(): EcommerceOrder
    {
        $carts = app(EcommerceCartService::class);
        $carts->addItem($this->user, $this->variantOf('Tee')->id, 2, self::ZONE_A);
        $carts->addItem($this->user, $this->variantOf('Mug')->id, 1, self::ZONE_A);
        $quote = app(EcommerceCheckoutQuoteService::class)->build($this->user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);

        return app(EcommerceCheckoutService::class)->place($this->user, [
            'client_token' => 'tok-'.bin2hex(random_bytes(6)), 'quote_token' => $quote['quote_token'], 'payment_method' => 'online',
            'address' => '12 MG Road', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];
    }

    private function payment(EcommerceOrder $order, ?float $amount = null, ?User $by = null): PaymentRequest
    {
        return PaymentRequest::query()->create([
            'id' => (string) Str::uuid(),
            'user_id' => ($by ?? $this->user)->id,
            'amount' => $amount ?? $order->grand_total,
            'payment_for' => 'ecommerce',
            'status' => 'S',
            'ecommerce_order_id' => $order->id,
            'is_paid' => true,
        ]);
    }

    private function settle(PaymentRequest $payment): void
    {
        app(EcommercePaymentSettlementService::class)->settle($payment, app(Database::class));
    }

    private function statuses(EcommerceOrder $order): array
    {
        return $order->subOrders()->orderBy('id')->get()->map(fn ($s) => $s->status->value)->all();
    }

    // ------------------------------------------------------------------ placing

    public function test_an_online_order_is_held_unpaid_and_sellers_are_not_told(): void
    {
        $order = $this->placeOnline();

        $this->assertSame('online', $order->payment_method);
        $this->assertFalse($order->is_paid);
        $this->assertSame(['pending_payment', 'pending_payment'], $this->statuses($order));
        $this->assertEqualsWithDelta(now()->addMinutes(15)->timestamp, $order->payment_expires_at->timestamp, 5);
        $this->assertSame(2, $this->variantOf('Tee')->fresh()->reserved_qty, 'stock is held while paying');
        $this->assertNull($order->subOrders[0]->seller_confirm_by);
        $this->assertSame([], $this->pathsUnder('ecommerce-store-'), 'nothing in any seller feed');
        $this->assertSame([], $this->pushesTo('seller-token-'.$this->s1->id));
        $this->assertCount(1, $this->pathsUnder('ecommerce-customer-orders/'.$this->user->id.'/'), 'the customer feed shows it at once');
    }

    public function test_the_payment_window_follows_the_setting(): void
    {
        Setting::query()->updateOrCreate(['name' => 'ecommerce_order_auto_cancel_mins'], ['value' => '30']);
        $order = $this->placeOnline();
        $this->assertEqualsWithDelta(now()->addMinutes(30)->timestamp, $order->payment_expires_at->timestamp, 5);
    }

    public function test_sellers_cannot_see_or_act_on_an_unpaid_order(): void
    {
        $order = $this->placeOnline();
        [$a] = $order->subOrders;
        \Modules\Ecommerce\Models\EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $this->s1->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        Sanctum::actingAs(User::query()->findOrFail($this->s1->user_id));

        $this->getJson('/api/v1/ecommerce/store/orders?tab=new')->assertOk()->assertJsonCount(0, 'data')->assertJsonPath('meta.counts.new', 0);
        $this->getJson("/api/v1/ecommerce/store/orders/{$a->id}")->assertNotFound();
        $this->postJson("/api/v1/ecommerce/store/orders/{$a->id}/confirm")->assertNotFound();
        $this->assertSame('pending_payment', $a->fresh()->status->value);
    }

    public function test_the_api_shows_what_is_due_and_hides_the_delivery_code_until_paid(): void
    {
        $order = $this->placeOnline();
        Sanctum::actingAs($this->user);

        $json = $this->getJson("/api/v1/ecommerce/orders/{$order->id}")->assertOk()->json('data');
        $this->assertTrue($json['payment_due']);
        $this->assertEquals(335, $json['amount_due']);
        $this->assertSame('awaiting_payment', $json['status']);
        $this->assertNotNull($json['payment_expires_at']);
        $this->assertNull($json['sub_orders'][0]['delivery_code']);
        $this->assertTrue($json['sub_orders'][0]['can_cancel']);
    }

    // ---------------------------------------------------------------- validator

    public function test_the_validator_only_lets_the_owner_pay_the_exact_amount_due_in_time(): void
    {
        $order = $this->placeOnline();
        $validator = app(EcommercePaymentValidator::class);
        $ok = ['ecommerce_order_id' => $order->id, 'user_id' => $this->user->id, 'amount' => 335];

        $validator->assertCanPay($ok);   // does not throw
        $this->assertSame('ecommerce', $validator->normalizePaymentParams($ok)['payment_for']);

        $other = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve']));
        $this->assertInstanceOf(ValidationException::class, $this->thrown(fn () => $validator->assertCanPay(['user_id' => $other->id] + $ok)));
        $this->assertInstanceOf(ValidationException::class, $this->thrown(fn () => $validator->assertCanPay(['amount' => 300] + $ok)));
        $this->assertInstanceOf(ValidationException::class, $this->thrown(fn () => $validator->assertCanPay(['ecommerce_order_id' => (string) Str::uuid()] + $ok)));

        $order->update(['payment_expires_at' => now()->subMinute()]);
        $this->assertInstanceOf(ValidationException::class, $this->thrown(fn () => $validator->assertCanPay($ok)), 'window over');
    }

    public function test_the_amount_due_shrinks_when_a_seller_share_is_cancelled(): void
    {
        $order = $this->placeOnline();
        $this->orders->cancelByCustomer($order->subOrders[1]->id, $this->user);
        $validator = app(EcommercePaymentValidator::class);
        $base = ['ecommerce_order_id' => $order->id, 'user_id' => $this->user->id];

        $validator->assertCanPay($base + ['amount' => 245]);
        $this->assertInstanceOf(ValidationException::class, $this->thrown(fn () => $validator->assertCanPay($base + ['amount' => 335])));
    }

    public function test_paid_and_cash_orders_cannot_be_paid_again(): void
    {
        $order = $this->placeOnline();
        $this->settle($this->payment($order));
        $validator = app(EcommercePaymentValidator::class);

        $e = $this->thrown(fn () => $validator->assertCanPay(['ecommerce_order_id' => $order->id, 'user_id' => $this->user->id, 'amount' => 335]));
        $this->assertStringContainsString('already paid', $e->getMessage());
    }

    // --------------------------------------------------------------- settlement

    public function test_settling_releases_the_order_to_the_sellers(): void
    {
        $this->s2->update(['auto_accept_orders' => true]);
        $order = $this->placeOnline();

        $this->settle($this->payment($order));

        $order = $order->fresh();
        $this->assertTrue($order->is_paid);
        $this->assertNotNull($order->paid_at);
        $this->assertNull($order->payment_expires_at);
        $this->assertSame(['placed', 'seller_confirmed'], $this->statuses($order));
        $this->assertNotNull($order->subOrders[0]->seller_confirm_by, 'the confirm clock starts when paid');
        $this->assertNull($order->subOrders[1]->seller_confirm_by);

        $this->assertNotEmpty($this->pathsUnder('ecommerce-store-orders/'.$this->s1->id.'/'));
        $this->assertCount(1, $this->pushesTo('seller-token-'.$this->s1->id));
        $this->assertCount(1, $this->pushesTo('seller-token-'.$this->s2->id));
        $this->assertSame(0, EcommerceRefundRequest::query()->count());
        $this->assertSame(2, $this->variantOf('Tee')->fresh()->reserved_qty, 'still reserved until packed');
    }

    public function test_a_repeated_gateway_callback_changes_nothing(): void
    {
        $order = $this->placeOnline();
        $payment = $this->payment($order);

        $this->settle($payment);
        $events = DB::table('ecommerce_order_events')->count();
        $pushes = count($this->pushesTo('seller-token-'.$this->s1->id));
        $confirmBy = $order->subOrders()->first()->seller_confirm_by;

        $this->settle($payment);
        $this->settle($this->payment($order));   // even a second payment row for the same order

        $this->assertSame($events, DB::table('ecommerce_order_events')->count());
        $this->assertCount($pushes, $this->pushesTo('seller-token-'.$this->s1->id));
        $this->assertEquals($confirmBy, $order->subOrders()->first()->seller_confirm_by);
        $this->assertSame(0, EcommerceRefundRequest::query()->count());
    }

    public function test_a_cancelled_share_stays_dead_and_the_money_paid_for_it_is_queued_for_refund(): void
    {
        $order = $this->placeOnline();
        $payment = $this->payment($order);   // the customer started paying the full 335 on the gateway page
        $this->orders->cancelByCustomer($order->subOrders[1]->id, $this->user);   // ...then dropped seller two

        $this->settle($payment);

        $this->assertSame(['placed', 'cancelled'], $this->statuses($order));
        $refund = EcommerceRefundRequest::query()->sole();
        $this->assertSame(90.0, $refund->refund_amount);
        $this->assertNull($refund->ecommerce_sub_order_id, 'a whole-payment excess, not a seller share');
        $this->assertSame('requested', $refund->status);
        $this->assertSame(0, $this->pushesTo('seller-token-'.$this->s2->id) === [] ? 0 : 1, 'seller two never heard of it');
    }

    public function test_a_payment_for_an_expired_order_does_not_revive_it(): void
    {
        $order = $this->placeOnline();
        $order->update(['payment_expires_at' => now()->subMinute()]);
        $this->orders->expireUnpaid();
        $this->assertSame(['expired', 'expired'], $this->statuses($order));
        $this->assertSame(0, $this->variantOf('Tee')->fresh()->reserved_qty);

        $this->settle($this->payment($order));

        $this->assertSame(['expired', 'expired'], $this->statuses($order), 'still expired');
        $this->assertSame(0, $this->variantOf('Tee')->fresh()->reserved_qty, 'stock not re-held');
        $refund = EcommerceRefundRequest::query()->sole();
        $this->assertSame(335.0, $refund->refund_amount);
        $this->assertSame([], $this->pathsUnder('ecommerce-store-orders/'));
        $this->assertSame([], $this->pushesTo('seller-token-'.$this->s1->id));
    }

    public function test_less_than_the_amount_due_does_not_release_the_goods(): void
    {
        $order = $this->placeOnline();

        $this->settle($this->payment($order, 100));

        $this->assertSame(['pending_payment', 'pending_payment'], $this->statuses($order));
        $this->assertFalse($order->fresh()->is_paid);
    }

    // ------------------------------------------------------------------- sweep

    public function test_the_sweep_releases_only_overdue_unpaid_orders(): void
    {
        $overdue = $this->placeOnline();
        $overdue->update(['payment_expires_at' => now()->subMinute()]);

        $carts = app(EcommerceCartService::class);
        $carts->addItem($this->user, $this->variantOf('Tee')->id, 1, self::ZONE_A);
        $quote = app(EcommerceCheckoutQuoteService::class)->build($this->user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);
        $fresh = app(EcommerceCheckoutService::class)->place($this->user, [
            'client_token' => 'second-order', 'quote_token' => $quote['quote_token'], 'payment_method' => 'online',
            'address' => 'x', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];

        $this->assertSame(2, $this->orders->expireUnpaid());

        $this->assertSame(['expired', 'expired'], $this->statuses($overdue));
        $this->assertSame(['pending_payment'], $this->statuses($fresh), 'still inside its window');
        $this->assertSame(1, $this->variantOf('Tee')->fresh()->reserved_qty, 'only the live order still holds stock');
        $this->assertSame(0, EcommerceRefundRequest::query()->count(), 'nothing was paid, nothing to refund');
        $this->assertSame(0, $this->orders->expireUnpaid(), 'sweeping again changes nothing');
    }

    public function test_a_paid_order_is_never_swept(): void
    {
        $order = $this->placeOnline();
        $this->settle($this->payment($order));
        DB::table('ecommerce_orders')->where('id', $order->id)->update(['payment_expires_at' => now()->subDay()]);   // stale value

        $this->assertSame(0, $this->orders->expireUnpaid());
        $this->assertSame(['placed', 'placed'], $this->statuses($order));
    }

    public function test_the_customer_is_told_when_the_window_ends_but_sellers_are_not(): void
    {
        $order = $this->placeOnline();
        $order->update(['payment_expires_at' => now()->subMinute()]);
        $this->orders->expireUnpaid();

        $pushes = $this->pushesTo('customer-token');
        $this->assertNotEmpty($pushes);
        $this->assertSame('ecommerce_order', $pushes[0]['data']['push_type']);
        $this->assertStringContainsString('payment was not completed', $pushes[0]['body']);
        $this->assertSame([], $this->pushesTo('seller-token-'.$this->s1->id));
        $this->assertSame('cancelled', $this->tree['ecommerce-customer-orders/'.$this->user->id.'/'.$order->id]['status']);
    }

    public function test_the_command_runs_both_sweeps(): void
    {
        $order = $this->placeOnline();
        $order->update(['payment_expires_at' => now()->subMinute()]);

        $this->artisan('ecommerce:expire-unconfirmed')->expectsOutputToContain('released 2 unpaid')->assertSuccessful();
    }

    // ------------------------------------------------------------- cancelling

    public function test_abandoning_an_unpaid_order_releases_everything_and_refunds_nothing(): void
    {
        $order = $this->placeOnline();
        Sanctum::actingAs($this->user);

        $json = $this->postJson("/api/v1/ecommerce/orders/{$order->id}/cancel-unpaid")->assertOk()->json('data');

        $this->assertSame(['cancelled', 'cancelled'], $this->statuses($order));
        $this->assertSame('cancelled', $json['status']);
        $this->assertFalse($json['payment_due']);
        $this->assertSame(0, $this->variantOf('Tee')->fresh()->reserved_qty);
        $this->assertSame(0, EcommerceRefundRequest::query()->count());
        $this->assertSame([], $this->pushesTo('seller-token-'.$this->s1->id), 'sellers never saw it');
        $this->assertSame([], $this->pathsUnder('ecommerce-store-orders/'));

        $this->postJson("/api/v1/ecommerce/orders/{$order->id}/cancel-unpaid")->assertStatus(409)->assertJsonPath('error_code', 'cannot_cancel');
    }

    public function test_one_customer_cannot_cancel_anothers_unpaid_order(): void
    {
        $order = $this->placeOnline();
        Sanctum::actingAs(User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve'])));

        $this->postJson("/api/v1/ecommerce/orders/{$order->id}/cancel-unpaid")->assertNotFound();
        $this->assertSame(['pending_payment', 'pending_payment'], $this->statuses($order));
    }

    // ----------------------------------------------------------------- refunds

    public function test_rejecting_an_online_paid_share_queues_a_gateway_refund_instead_of_crediting_the_wallet(): void
    {
        $order = $this->placeOnline();
        $this->settle($this->payment($order));
        [$a] = $order->subOrders;

        $sub = $this->orders->reject($a->id, $this->s1->id, 'No stock');

        $refund = EcommerceRefundRequest::query()->sole();
        $this->assertSame($a->id, $refund->ecommerce_sub_order_id);
        $this->assertSame(245.0, $refund->refund_amount);
        $this->assertSame('requested', $refund->status);
        $this->assertSame('seller', $refund->cancelled_by);
        $this->assertNotNull($refund->payment_id);
        $this->assertSame(0, DB::table('user_wallet_history')->count(), 'wallet untouched');
        $this->assertSame(0.0, $sub->refunded_amount, 'not refunded until an admin does it');
        $this->assertSame(0.0, $order->fresh()->refunded_total);

        Sanctum::actingAs($this->user);
        $json = $this->getJson("/api/v1/ecommerce/orders/{$order->id}")->json('data');
        $this->assertSame(['status' => 'requested', 'amount' => 245], $json['sub_orders'][0]['refund']);
        $this->assertStringContainsString('requested', $this->pushesTo('customer-token')[array_key_last($this->pushesTo('customer-token'))]['body']);
    }

    public function test_the_same_failure_never_queues_two_refunds(): void
    {
        $order = $this->placeOnline();
        $this->settle($this->payment($order));
        [$a] = $order->subOrders;
        $this->orders->reject($a->id, $this->s1->id, 'No stock');

        $sub = $a->fresh(['order']);
        DB::transaction(fn () => app(EcommerceRefundService::class)->refundSubOrder($sub, $sub->order, 'seller'));

        $this->assertSame(1, EcommerceRefundRequest::query()->count());
    }

    public function test_cancelling_before_paying_queues_nothing_and_after_paying_queues_one(): void
    {
        $order = $this->placeOnline();
        $this->orders->cancelByCustomer($order->subOrders[0]->id, $this->user);
        $this->assertSame(0, EcommerceRefundRequest::query()->count());

        $this->settle($this->payment($order, 90));
        $this->orders->cancelByCustomer($order->subOrders[1]->id, $this->user);
        $refund = EcommerceRefundRequest::query()->sole();
        $this->assertSame(90.0, $refund->refund_amount);
        $this->assertSame('customer', $refund->cancelled_by);
    }

    public function test_an_admin_completing_a_refund_records_it_and_tells_the_customer(): void
    {
        $order = $this->placeOnline();
        $this->settle($this->payment($order));
        [$a] = $order->subOrders;
        $this->orders->reject($a->id, $this->s1->id, 'No stock');
        $refund = EcommerceRefundRequest::query()->sole();
        $pushesBefore = count($this->pushesTo('customer-token'));

        $this->assertSame(422, $this->thrownStatus(fn () => app(EcommerceRefundService::class)->complete($refund, 1, '')), 'the provider reference is required');

        $done = app(EcommerceRefundService::class)->complete($refund, 1, 'pi_123', 'Refunded in the dashboard');

        $this->assertSame('completed', $done->status);
        $this->assertSame('pi_123', $done->psp_reference);
        $this->assertSame(245.0, $a->fresh()->refunded_amount);
        $this->assertSame(245.0, $order->fresh()->refunded_total);
        $this->assertCount($pushesBefore + 1, $this->pushesTo('customer-token'));
        $this->assertStringContainsString('Refund processed', collect($this->pushesTo('customer-token'))->last()['title']);
        $feed = $this->tree['ecommerce-customer-orders/'.$this->user->id.'/'.$order->id];
        $this->assertEquals(245, $feed['refunded_total']);
        $this->assertFalse($feed['subs'][(string) $a->id]['refund_pending']);

        $this->assertSame(422, $this->thrownStatus(fn () => app(EcommerceRefundService::class)->complete($done, 1, 'pi_again')), 'cannot be completed twice');
        $this->assertSame(245.0, $order->fresh()->refunded_total, 'credited once');
    }

    public function test_a_declined_refund_credits_nothing(): void
    {
        $order = $this->placeOnline();
        $this->settle($this->payment($order));
        $this->orders->reject($order->subOrders[0]->id, $this->s1->id, 'No stock');
        $refund = EcommerceRefundRequest::query()->sole();

        $declined = app(EcommerceRefundService::class)->decline($refund, 1, 'Already refunded by the bank');

        $this->assertSame('declined', $declined->status);
        $this->assertSame(0.0, $order->fresh()->refunded_total);
        $this->assertSame(422, $this->thrownStatus(fn () => app(EcommerceRefundService::class)->decline($declined, 1)));
    }

    public function test_wallet_orders_are_still_refunded_to_the_wallet(): void
    {
        DB::table('user_wallet')->insert(['id' => (string) Str::uuid(), 'user_id' => $this->user->id, 'amount_balance' => 1000, 'amount_added' => 1000, 'amount_spent' => 0]);
        $carts = app(EcommerceCartService::class);
        $carts->addItem($this->user, $this->variantOf('Tee')->id, 2, self::ZONE_A);
        $quote = app(EcommerceCheckoutQuoteService::class)->build($this->user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);
        $order = app(EcommerceCheckoutService::class)->place($this->user, [
            'client_token' => 'wallet-order', 'quote_token' => $quote['quote_token'], 'payment_method' => 'wallet',
            'address' => 'x', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];

        $this->orders->reject($order->subOrders[0]->id, $this->s1->id, 'No stock');

        $this->assertEquals(1000.0, (float) DB::table('user_wallet')->value('amount_balance'));
        $this->assertSame(0, EcommerceRefundRequest::query()->count());
    }

    public function test_the_admin_refund_endpoints_complete_and_decline(): void
    {
        $order = $this->placeOnline();
        $this->settle($this->payment($order));
        $this->orders->reject($order->subOrders[0]->id, $this->s1->id, 'No stock');
        $this->orders->reject($order->subOrders[1]->id, $this->s2->id, 'No stock');
        [$first, $second] = EcommerceRefundRequest::query()->orderBy('id')->get();

        $admin = User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Admin']));
        Sanctum::actingAs($admin);
        $this->withoutMiddleware();

        $list = $this->getJson('/ecommerce/admin/refund-requests/list?status=requested')->assertOk()->json('data');
        $this->assertCount(2, $list);
        $this->assertSame('One', $list[1]['seller'] ?? $list[0]['seller']);

        $this->postJson("/ecommerce/admin/refund-requests/{$first->id}/approve", [])->assertStatus(422);
        $this->postJson("/ecommerce/admin/refund-requests/{$first->id}/approve", ['psp_reference' => 'ref-1'])->assertOk()->assertJsonPath('refund.status', 'completed');
        $this->postJson("/ecommerce/admin/refund-requests/{$second->id}/decline", ['admin_notes' => 'no'])->assertOk()->assertJsonPath('refund.status', 'declined');
        $this->getJson('/ecommerce/admin/refund-requests/list?status=requested')->assertOk()->assertJsonCount(0, 'data');
    }

    private function thrownStatus(callable $fn): int
    {
        $e = $this->thrown($fn);

        return $e instanceof \Symfony\Component\HttpKernel\Exception\HttpException ? $e->getStatusCode() : 0;
    }

    // -------------------------------------------------------------- customer feed

    public function test_the_customer_feed_follows_the_order_without_personal_data(): void
    {
        $order = $this->placeOnline();
        $path = 'ecommerce-customer-orders/'.$this->user->id.'/'.$order->id;

        $node = $this->tree[$path];
        $this->assertSame('awaiting_payment', $node['status']);
        $this->assertTrue($node['payment_due']);
        $this->assertSame($order->order_no, $node['order_no']);

        $this->settle($this->payment($order));
        $this->assertSame('processing', $this->tree[$path]['status']);
        $this->assertFalse($this->tree[$path]['payment_due']);

        $this->orders->confirm($order->subOrders[0]->id, $this->s1->id);
        $this->orders->reject($order->subOrders[1]->id, $this->s2->id, 'No stock');
        $subs = $this->tree[$path]['subs'];
        $this->assertSame('seller_confirmed', $subs[(string) $order->subOrders[0]->id]['status']);
        $this->assertSame('seller_rejected', $subs[(string) $order->subOrders[1]->id]['status']);
        $this->assertTrue($subs[(string) $order->subOrders[1]->id]['refund_pending']);

        $json = json_encode($this->tree[$path]);
        $this->assertStringNotContainsString('9990001', $json, 'no phone number');
        $this->assertStringNotContainsString('MG Road', $json, 'no address');
        $this->assertStringNotContainsString('Tee', $json, 'no item names');
    }

    public function test_every_customer_push_carries_the_routing_fields(): void
    {
        $order = $this->placeOnline();
        $this->settle($this->payment($order));
        $this->orders->confirm($order->subOrders[0]->id, $this->s1->id);
        $this->orders->pack($order->subOrders[0]->id, $this->s1->id);

        $pushes = $this->pushesTo('customer-token');
        $this->assertCount(2, $pushes, 'confirmed + packed');
        foreach ($pushes as $p) {
            $this->assertSame('ecommerce_order', $p['data']['push_type']);
            $this->assertSame($order->id, $p['data']['order_id']);
            $this->assertArrayHasKey('sub_order_id', $p['data']);
        }
    }

    public function test_a_firebase_outage_never_breaks_payment_or_sweeps(): void
    {
        $order = $this->placeOnline();
        $this->firebaseDown = true;

        $this->settle($this->payment($order));
        $this->assertTrue($order->fresh()->is_paid);
        $this->assertSame(['placed', 'placed'], $this->statuses($order));

        $second = $this->placeOnlineAgain();
        $second->update(['payment_expires_at' => now()->subMinute()]);
        $this->assertSame(1, $this->orders->expireUnpaid());
    }

    private function placeOnlineAgain(): EcommerceOrder
    {
        app(EcommerceCartService::class)->addItem($this->user, $this->variantOf('Tee')->id, 1, self::ZONE_A);
        $quote = app(EcommerceCheckoutQuoteService::class)->build($this->user, ['lat' => 12.97, 'lng' => 77.59], self::ZONE_A);

        return app(EcommerceCheckoutService::class)->place($this->user, [
            'client_token' => 'again-'.bin2hex(random_bytes(4)), 'quote_token' => $quote['quote_token'], 'payment_method' => 'online',
            'address' => 'x', 'lat' => 12.97, 'lng' => 77.59,
        ], self::ZONE_A)['order'];
    }

    // ----------------------------------------------------------------- API gate

    public function test_online_checkout_is_refused_when_no_gateway_is_enabled(): void
    {
        Sanctum::actingAs($this->user);
        app(EcommerceCartService::class)->addItem($this->user, $this->variantOf('Tee')->id, 1, self::ZONE_A);
        $headers = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];
        $quote = $this->getJson('/api/v1/ecommerce/checkout/quote', $headers)->json('data.quote_token');

        $this->app->instance(\App\Services\PaymentGatewayListService::class, new class extends \App\Services\PaymentGatewayListService
        {
            public function __construct()
            {
            }

            public function listForApi(bool $includeSavedCards = true): array
            {
                return [['gateway' => 'stripe', 'enabled' => false, 'url' => 'https://pay.test/stripe']];
            }
        });
        $body = ['client_token' => 'gate-token-1', 'quote_token' => $quote, 'payment_method' => 'online', 'address' => 'x'];
        $this->postJson('/api/v1/ecommerce/checkout', $body, $headers)->assertStatus(422)->assertJsonValidationErrors('payment_method');
        $this->assertSame(0, EcommerceOrder::query()->count());

        $this->app->instance(\App\Services\PaymentGatewayListService::class, new class extends \App\Services\PaymentGatewayListService
        {
            public function __construct()
            {
            }

            public function listForApi(bool $includeSavedCards = true): array
            {
                return [['gateway' => 'stripe', 'enabled' => true, 'url' => 'https://pay.test/stripe']];
            }
        });
        $placed = $this->postJson('/api/v1/ecommerce/checkout', $body, $headers)->assertCreated()->json('data');
        $this->assertTrue($placed['payment_due']);
        $this->assertSame('awaiting_payment', $placed['status']);

        $this->getJson('/api/v1/ecommerce/payment-gateways')->assertOk()->assertJsonPath('data.0.gateway', 'stripe');
    }

    // ------------------------------------------------------------------ fixtures

    /** Real customer-API JSON for the mobile app's contract tests (only when ECOMMERCE_DUMP_FIXTURES is set). */
    public function test_dump_customer_order_fixtures(): void
    {
        $dir = getenv('ECOMMERCE_DUMP_FIXTURES');
        if (! $dir) {
            $this->markTestSkipped('Set ECOMMERCE_DUMP_FIXTURES=<dir> to write fixtures.');
        }
        @mkdir($dir, 0777, true);
        $dump = function (string $name, $json) use ($dir) {
            if (is_array($json)) {
                unset($json['debug']);
            }
            file_put_contents(rtrim($dir, '/')."/customer_{$name}.json", json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        };
        $headers = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];
        $gateways = fn (bool $enabled) => $this->app->instance(\App\Services\PaymentGatewayListService::class, new class($enabled) extends \App\Services\PaymentGatewayListService
        {
            public function __construct(private bool $enabled)
            {
            }

            public function listForApi(bool $includeSavedCards = true): array
            {
                return [['is_card' => false, 'gateway' => 'stripe', 'enabled' => $this->enabled, 'image' => 'https://pay.test/stripe.png', 'url' => 'https://pay.test/stripe']];
            }
        });
        Sanctum::actingAs($this->user);

        // --- checkout refusals
        $gateways(true);
        $this->getJson('/api/v1/ecommerce/checkout/quote', $headers)->assertStatus(422);   // empty cart
        $dump('checkout_cart_empty', $this->getJson('/api/v1/ecommerce/checkout/quote', $headers)->json());
        $dump('payment_gateways', $this->getJson('/api/v1/ecommerce/payment-gateways')->json());

        $carts = app(EcommerceCartService::class);
        $carts->addItem($this->user, $this->variantOf('Tee')->id, 2, self::ZONE_A);
        $carts->addItem($this->user, $this->variantOf('Mug')->id, 1, self::ZONE_A);
        $quote = $this->getJson('/api/v1/ecommerce/checkout/quote', $headers)->json('data.quote_token');
        $body = fn (string $token, string $method, string $client) => ['client_token' => $client, 'quote_token' => $token, 'payment_method' => $method, 'address' => '12 MG Road', 'contact_name' => 'Cara', 'contact_phone' => '9990001'];

        $dump('checkout_wallet_insufficient', $this->postJson('/api/v1/ecommerce/checkout', $body($quote, 'wallet', 'fx-wallet-1'), $headers)->assertStatus(422)->json());
        $gateways(false);
        $dump('checkout_online_unavailable', $this->postJson('/api/v1/ecommerce/checkout', $body($quote, 'online', 'fx-online-0'), $headers)->assertStatus(422)->json());
        $gateways(true);
        $this->variantOf('Tee')->update(['price' => 120]);
        $dump('checkout_quote_changed', $this->postJson('/api/v1/ecommerce/checkout', $body($quote, 'online', 'fx-online-0'), $headers)->assertStatus(409)->json());
        $this->variantOf('Tee')->update(['price' => 100]);
        $this->variantOf('Mug')->update(['stock_qty' => 0]);
        $dump('checkout_cart_has_issues', $this->getJson('/api/v1/ecommerce/checkout/quote', $headers)->assertStatus(422)->json());
        $this->variantOf('Mug')->update(['stock_qty' => 10]);
        $this->fakeShipping([11 => null]);
        $dump('checkout_quote_shipping_unavailable', $this->getJson('/api/v1/ecommerce/checkout/quote', $headers)->assertOk()->json());
        $dump('checkout_shipping_unavailable', $this->postJson('/api/v1/ecommerce/checkout', $body($this->getJson('/api/v1/ecommerce/checkout/quote', $headers)->json('data.quote_token'), 'online', 'fx-online-0'), $headers)->assertStatus(422)->json());
        $this->fakeShipping([]);

        // --- an online order awaiting payment
        $quote = $this->getJson('/api/v1/ecommerce/checkout/quote', $headers)->json('data.quote_token');
        $pending = $this->postJson('/api/v1/ecommerce/checkout', $body($quote, 'online', 'fx-online-1'), $headers)->assertCreated()->json();
        $dump('order_online_pending', $pending);
        $pendingId = $pending['data']['id'];
        $dump('order_detail_pending', $this->getJson("/api/v1/ecommerce/orders/{$pendingId}")->json());

        // --- paid, then seller one packs and seller two rejects (refund queued): mixed outcomes
        $this->settle($this->payment(EcommerceOrder::query()->findOrFail($pendingId)));
        $order = EcommerceOrder::query()->findOrFail($pendingId);
        $this->orders->confirm($order->subOrders[0]->id, $this->s1->id);
        $this->orders->pack($order->subOrders[0]->id, $this->s1->id);
        $this->orders->reject($order->subOrders[1]->id, $this->s2->id, 'Out of stock');
        $dump('order_detail_mixed', $this->getJson("/api/v1/ecommerce/orders/{$pendingId}")->assertOk()->json());
        $dump('order_cancel_conflict', $this->postJson("/api/v1/ecommerce/orders/{$pendingId}/sub-orders/{$order->subOrders[0]->id}/cancel")->assertStatus(409)->json());
        $dump('order_cancel_unpaid_conflict', $this->postJson("/api/v1/ecommerce/orders/{$pendingId}/cancel-unpaid")->assertStatus(409)->json());

        // --- a cash order the customer cancels (one seller), then an unpaid order they abandon
        $carts->addItem($this->user, $this->variantOf('Tee')->id, 1, self::ZONE_A);
        $quote = $this->getJson('/api/v1/ecommerce/checkout/quote', $headers)->json('data.quote_token');
        $cod = $this->postJson('/api/v1/ecommerce/checkout', $body($quote, 'cod', 'fx-cod-1'), $headers)->assertCreated()->json('data');
        $dump('order_sub_cancelled', $this->postJson("/api/v1/ecommerce/orders/{$cod['id']}/sub-orders/{$cod['sub_orders'][0]['id']}/cancel", ['reason' => 'Changed my mind'])->assertOk()->json());

        $carts->addItem($this->user, $this->variantOf('Mug')->id, 1, self::ZONE_A);
        $quote = $this->getJson('/api/v1/ecommerce/checkout/quote', $headers)->json('data.quote_token');
        $unpaid = $this->postJson('/api/v1/ecommerce/checkout', $body($quote, 'online', 'fx-online-2'), $headers)->assertCreated()->json('data');
        $dump('order_cancelled_unpaid', $this->postJson("/api/v1/ecommerce/orders/{$unpaid['id']}/cancel-unpaid")->assertOk()->json());

        // --- one more awaiting payment so the list shows every shape
        $carts->addItem($this->user, $this->variantOf('Tee')->id, 1, self::ZONE_A);
        $quote = $this->getJson('/api/v1/ecommerce/checkout/quote', $headers)->json('data.quote_token');
        $this->postJson('/api/v1/ecommerce/checkout', $body($quote, 'online', 'fx-online-3'), $headers)->assertCreated();
        $dump('orders_list', $this->getJson('/api/v1/ecommerce/orders')->assertOk()->json());
        $dump('orders_list_empty', ['success' => true, 'data' => [], 'meta' => ['current_page' => 1, 'last_page' => 1, 'per_page' => 15, 'total' => 0, 'has_more' => false]]);
    }
}
