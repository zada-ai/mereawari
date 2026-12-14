<?php

namespace Tests\Feature\Courier;

use App\Models\Driver\Cod\DriverCodBalance;
use App\Models\Payment\UserWalletHistory;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierCodPayoutService;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierZoneResolver;

/**
 * Goods cash a driver collects from recipients is owed on to the SENDER: credited to their wallet
 * after a hold, or flagged for an admin when the sender has no wallet (a walk-in booking).
 */
class CourierCodPayoutTest extends CourierTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPricing();
        $this->setting('courier_cod_payout_hold_hours', '24');
        $this->setting('food_cod_outstanding_limit', '100000');
    }

    private function codPayload(array $overrides = [], float $cod = 250): array
    {
        $payload = $this->jobPayload($overrides);
        $payload['stops'][1]['cod_amount'] = $cod;

        return $payload;
    }

    /** Create, claim and fully deliver a job. */
    private function deliver(array $payload, $driver = null): CourierOrder
    {
        $driver ??= $this->makeDriver();
        $order = app(CourierOrderService::class)->create($payload);
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        $stops = app(CourierStopService::class);
        foreach ($claimed->stops->where('type', 'pickup') as $p) {
            $stops->arrive($driver, $p->id);
            $stops->complete($driver, $p->id);
        }
        foreach ($claimed->stops->where('type', 'dropoff') as $d) {
            $stops->arrive($driver, $d->id);
            $stops->complete($driver, $d->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);
        }

        return CourierOrder::find($order->id);
    }

    private function payouts(): CourierCodPayoutService
    {
        return app(CourierCodPayoutService::class);
    }

    private function payoutRows()
    {
        return UserWalletHistory::query()->where('remarks', 'courier_cod_payout');
    }

    public function test_goods_cash_is_scheduled_for_the_sender_but_not_paid_during_the_hold(): void
    {
        $sender = $this->makeCustomer(0);

        $order = $this->deliver($this->codPayload(['user_id' => $sender->id, 'payment_method' => 'cash']));

        $this->assertSame('held', $order->cod_payout_status);
        $this->assertEquals(250, $order->cod_payout_amount);
        $this->assertEqualsWithDelta(now()->addHours(24)->timestamp, $order->cod_payout_due_at->timestamp, 5);
        $this->assertEquals(0, $this->walletBalance($sender->id), 'nothing leaves during the hold');
        $this->assertSame(0, $this->payoutRows()->count());
    }

    public function test_the_sweep_pays_only_once_the_hold_has_passed(): void
    {
        $sender = $this->makeCustomer(0);
        $order = $this->deliver($this->codPayload(['user_id' => $sender->id, 'payment_method' => 'cash']));

        $this->assertSame(0, $this->payouts()->payDue(), 'still within the hold');
        $this->assertEquals(0, $this->walletBalance($sender->id));

        $this->travel(25)->hours();
        $this->assertSame(1, $this->payouts()->payDue());

        $this->assertEquals(250, $this->walletBalance($sender->id));
        $paid = $order->fresh();
        $this->assertSame('paid', $paid->cod_payout_status);
        $this->assertNotNull($paid->cod_paid_out_at);
        $row = $this->payoutRows()->sole();
        $this->assertTrue((bool) $row->is_credit);
        $this->assertSame($order->id, $row->transaction_id);
        $this->assertEquals(250, $row->amount);
    }

    public function test_with_no_hold_configured_the_sender_is_paid_as_soon_as_it_is_delivered(): void
    {
        $this->setting('courier_cod_payout_hold_hours', '0');
        $sender = $this->makeCustomer(0);

        $order = $this->deliver($this->codPayload(['user_id' => $sender->id, 'payment_method' => 'cash']));

        $this->assertSame('paid', $order->cod_payout_status);
        $this->assertEquals(250, $this->walletBalance($sender->id));
    }

    public function test_a_longer_hold_setting_is_respected(): void
    {
        $this->setting('courier_cod_payout_hold_hours', '72');
        $order = $this->deliver($this->codPayload(['user_id' => $this->makeCustomer()->id, 'payment_method' => 'cash']));

        $this->assertEqualsWithDelta(now()->addHours(72)->timestamp, $order->cod_payout_due_at->timestamp, 5);
    }

    public function test_only_cash_actually_collected_is_paid_out(): void
    {
        $sender = $this->makeCustomer(0);
        $driver = $this->makeDriver();
        $payload = $this->jobPayload(['user_id' => $sender->id, 'payment_method' => 'cash']);
        $payload['stops'] = [
            ['type' => 'pickup', 'address' => 'P', 'latitude' => 12.90, 'longitude' => 77.60],
            ['type' => 'dropoff', 'address' => 'D1', 'latitude' => 12.92, 'longitude' => 77.60, 'cod_amount' => 100],
            ['type' => 'dropoff', 'address' => 'D2', 'latitude' => 12.94, 'longitude' => 77.60, 'cod_amount' => 300],
        ];
        $payload['parcels'] = [['pickup_index' => 0, 'dropoff_index' => 1], ['pickup_index' => 0, 'dropoff_index' => 2]];
        $claimed = app(CourierPoolService::class)->claim($driver, app(CourierOrderService::class)->create($payload)->id);
        $stops = app(CourierStopService::class);
        [$p, $d1, $d2] = $claimed->stops;
        $stops->arrive($driver, $p->id);
        $stops->complete($driver, $p->id);
        $stops->arrive($driver, $d1->id);
        $stops->fail($driver, $d1->id, 'recipient_unavailable'); // the 100 was never collected
        $stops->arrive($driver, $d2->id);
        $stops->complete($driver, $d2->id, [['type' => 'photo', 'file_path' => 'p.jpg']]);

        $order = CourierOrder::find($claimed->id);

        $this->assertEquals(300, $order->cod_payout_amount);
        $this->assertEquals(300, (float) DriverCodBalance::where('driver_id', $driver->id)->value('outstanding_amount')
            - ((float) $order->total_price - (float) $order->driver_amount),
            'the sender is owed exactly the goods cash the driver now owes the platform');
    }

    public function test_jobs_without_goods_cash_have_no_payout(): void
    {
        $order = $this->deliver($this->jobPayload(['user_id' => $this->makeCustomer()->id, 'payment_method' => 'cash']));

        $this->assertNull($order->cod_payout_status);
        $this->assertEquals(0, $order->cod_payout_amount);
    }

    public function test_a_failed_job_collected_nothing_so_pays_nothing(): void
    {
        $driver = $this->makeDriver();
        $order = app(CourierOrderService::class)->create($this->codPayload(['user_id' => $this->makeCustomer()->id, 'payment_method' => 'cash']));
        $claimed = app(CourierPoolService::class)->claim($driver, $order->id);
        app(CourierStopService::class)->fail($driver, $claimed->stops[0]->id, 'sender_unavailable');

        $this->assertNull(CourierOrder::find($order->id)->cod_payout_status);
    }

    public function test_the_payout_can_never_be_credited_twice(): void
    {
        $this->setting('courier_cod_payout_hold_hours', '0');
        $sender = $this->makeCustomer(0);
        $order = $this->deliver($this->codPayload(['user_id' => $sender->id, 'payment_method' => 'cash']));
        $this->assertEquals(250, $this->walletBalance($sender->id));

        // Even if something put it back to "held", the wallet history stops a second credit.
        CourierOrder::query()->whereKey($order->id)->update(['cod_payout_status' => 'held', 'cod_payout_due_at' => now()->subHour()]);
        $this->payouts()->payDue();
        $this->payouts()->payDue();

        $this->assertEquals(250, $this->walletBalance($sender->id));
        $this->assertSame(1, $this->payoutRows()->count());
        $this->assertSame('paid', $order->fresh()->cod_payout_status);
    }

    public function test_a_walk_in_sender_has_no_wallet_so_it_waits_for_an_admin(): void
    {
        $order = $this->deliver($this->codPayload(['payment_method' => 'cash'])); // no user_id

        $this->assertSame('manual', $order->cod_payout_status);
        $this->assertNull($order->cod_payout_due_at);
        $this->travel(30)->days();
        $this->assertSame(0, $this->payouts()->payDue(), 'the sweep never touches manual payouts');
        $this->assertSame(0, $this->payoutRows()->count());

        $paid = $this->payouts()->markPaidManually($order, 'Bank transfer REF123');

        $this->assertSame('paid', $paid->cod_payout_status);
        $this->assertSame('Bank transfer REF123', $paid->cod_payout_note);
        $this->assertNotNull($paid->cod_paid_out_at);
        try {
            $this->payouts()->markPaidManually($paid, 'again'); // cannot be recorded twice
            $this->fail('A second manual payment must be refused');
        } catch (CourierException $e) {
            $this->assertSame('payout_not_changeable', $e->errorCode);
        }
    }

    public function test_a_wallet_payout_cannot_be_marked_paid_by_hand(): void
    {
        $order = $this->deliver($this->codPayload(['user_id' => $this->makeCustomer()->id, 'payment_method' => 'cash']));

        try {
            $this->payouts()->markPaidManually($order, 'sneaky');
            $this->fail('A held wallet payout must not be closable by hand');
        } catch (CourierException $e) {
            $this->assertSame('payout_not_changeable', $e->errorCode);
        }
        $this->assertSame('held', $order->fresh()->cod_payout_status);
    }

    public function test_a_withheld_payout_is_skipped_until_it_is_resumed(): void
    {
        $sender = $this->makeCustomer(0);
        $order = $this->deliver($this->codPayload(['user_id' => $sender->id, 'payment_method' => 'cash']));

        $this->payouts()->withhold($order, 'recipient disputes the parcel');
        $this->travel(48)->hours();
        $this->assertSame(0, $this->payouts()->payDue(), 'frozen even though the hold has long passed');
        $this->assertEquals(0, $this->walletBalance($sender->id));
        $this->assertSame('recipient disputes the parcel', $order->fresh()->cod_payout_note);

        $resumed = $this->payouts()->resume($order->fresh());
        $this->assertSame('held', $resumed->cod_payout_status);
        $this->assertTrue($this->payouts()->payIfDue($resumed), 'due straight away once resumed');
        $this->assertEquals(250, $this->walletBalance($sender->id));
    }

    public function test_a_paid_payout_cannot_be_withheld_and_only_a_withheld_one_can_resume(): void
    {
        $this->setting('courier_cod_payout_hold_hours', '0');
        $order = $this->deliver($this->codPayload(['user_id' => $this->makeCustomer()->id, 'payment_method' => 'cash']));
        $this->assertSame('paid', $order->cod_payout_status);

        foreach ([fn () => $this->payouts()->withhold($order, 'too late'), fn () => $this->payouts()->resume($order)] as $attempt) {
            try {
                $attempt();
                $this->fail('A paid payout must not change');
            } catch (CourierException $e) {
                $this->assertSame('payout_not_changeable', $e->errorCode);
            }
        }
    }

    public function test_a_withheld_walk_in_payout_resumes_as_manual(): void
    {
        $order = $this->deliver($this->codPayload(['payment_method' => 'cash']));
        $this->payouts()->withhold($order, 'review');

        $resumed = $this->payouts()->resume($order->fresh());

        $this->assertSame('manual', $resumed->cod_payout_status);
    }

    public function test_the_scheduled_command_pays_due_payouts_and_says_so(): void
    {
        $this->setting('courier-delivery-addon', '1');
        $sender = $this->makeCustomer(0);
        $this->deliver($this->codPayload(['user_id' => $sender->id, 'payment_method' => 'cash']));
        $this->travel(25)->hours();

        $this->artisan('courier:settle-pending')->expectsOutputToContain('paid out 1 goods-cash payout')->assertSuccessful();

        $this->assertEquals(250, $this->walletBalance($sender->id));
    }

    // ---- admin endpoints ---------------------------------------------------------------------

    private function asAdmin(): void
    {
        $this->withoutMiddleware();
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
    }

    public function test_money_actions_are_admin_only_and_not_offered_to_dispatcher_pro(): void
    {
        foreach (['withhold', 'resume', 'mark-paid'] as $action) {
            $this->assertTrue(Route::has("courier.admin.orders.payout.$action"));
            $this->assertFalse(Route::has("courier.pro.orders.payout.$action"), "$action must not exist for dispatchers");
            $this->assertContains('courier_admin', Route::getRoutes()->getByName("courier.admin.orders.payout.$action")->gatherMiddleware());
        }
    }

    public function test_an_admin_can_withhold_resume_and_mark_paid_over_http(): void
    {
        $this->asAdmin();
        $sender = $this->makeCustomer(0);
        $held = $this->deliver($this->codPayload(['user_id' => $sender->id, 'payment_method' => 'cash']));
        $walkIn = $this->deliver($this->codPayload(['payment_method' => 'cash']));

        $this->postJson("/courier/admin/orders/{$held->id}/cod-payout/withhold", [])->assertStatus(422); // a reason is required
        $this->postJson("/courier/admin/orders/{$held->id}/cod-payout/withhold", ['reason' => 'dispute'])->assertOk();
        $this->assertSame('withheld', $held->fresh()->cod_payout_status);

        // Lifting a withhold means the question is settled, so it is paid straight away.
        $this->postJson("/courier/admin/orders/{$held->id}/cod-payout/resume")->assertOk();
        $this->assertSame('paid', $held->fresh()->cod_payout_status);
        $this->assertEquals(250, $this->walletBalance($sender->id));

        $this->postJson("/courier/admin/orders/{$walkIn->id}/cod-payout/mark-paid", [])->assertStatus(422); // a note is required
        $this->postJson("/courier/admin/orders/{$walkIn->id}/cod-payout/mark-paid", ['note' => 'cash handed over'])->assertOk();
        $this->assertSame('paid', $walkIn->fresh()->cod_payout_status);
        $this->postJson("/courier/admin/orders/{$walkIn->id}/cod-payout/mark-paid", ['note' => 'again'])
            ->assertStatus(409)->assertJsonPath('error_code', 'payout_not_changeable');
    }

    public function test_resuming_pays_straight_away_when_the_hold_has_already_passed(): void
    {
        $this->asAdmin();
        $sender = $this->makeCustomer(0);
        $order = $this->deliver($this->codPayload(['user_id' => $sender->id, 'payment_method' => 'cash']));
        $this->payouts()->withhold($order, 'checking');
        $this->travel(48)->hours();

        $this->postJson("/courier/admin/orders/{$order->id}/cod-payout/resume")->assertOk();

        $this->assertEquals(250, $this->walletBalance($sender->id));
        $this->assertSame('paid', $order->fresh()->cod_payout_status);
    }

    public function test_the_admin_page_and_dashboard_show_payout_state_and_totals(): void
    {
        $this->asAdmin();
        $held = $this->deliver($this->codPayload(['user_id' => $this->makeCustomer()->id, 'payment_method' => 'cash']));
        $this->deliver($this->codPayload(['payment_method' => 'cash'], 400)); // walk-in -> manual
        $inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest'];

        $page = $this->withHeaders($inertia)->get("/courier/admin/orders/view/{$held->id}")->assertOk();
        $this->assertSame('held', $page->json('props.order.cod_payout.status'));
        $this->assertEquals(250, $page->json('props.order.cod_payout.amount'));
        $this->assertTrue($page->json('props.order.cod_payout.sender_has_wallet'));

        $stats = $this->getJson('/courier/admin/dashboard/stats')->assertOk();
        $this->assertEquals(250, $stats->json('cod_payouts.held'));
        $this->assertEquals(400, $stats->json('cod_payouts.manual'));
        $this->assertSame(1, $stats->json('cod_payouts.manual_count'));
    }

    // ---- what the customer sees --------------------------------------------------------------

    public function test_the_sender_sees_pending_then_paid_and_never_internal_states(): void
    {
        $this->setting('courier-delivery-addon', '1');
        \DB::table('zones')->insert(['id' => 'z1', 'name' => 'C', 'active' => true]);
        $this->app->instance(CourierZoneResolver::class, new class extends CourierZoneResolver {
            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return 'z1';
            }
        });
        $sender = $this->makeCustomer(0);
        Sanctum::actingAs($sender);
        $order = $this->deliver($this->codPayload(['user_id' => $sender->id, 'payment_method' => 'cash']));

        $pending = $this->getJson("/api/v1/courier/orders/{$order->id}")->assertOk()->json('data.cod_payout');
        $this->assertSame('pending', $pending['status']);
        $this->assertEquals(250, $pending['amount']);
        $this->assertNotNull($pending['due_at']);

        $this->payouts()->withhold($order, 'internal dispute note');
        $withheld = $this->getJson("/api/v1/courier/orders/{$order->id}")->json('data.cod_payout');
        $this->assertSame('pending', $withheld['status'], 'a sender is not told about an internal hold');
        $this->assertStringNotContainsString('dispute', json_encode($withheld));

        $this->payouts()->resume($order->fresh());
        $this->travel(25)->hours();
        $this->payouts()->payDue();
        $paid = $this->getJson("/api/v1/courier/orders/{$order->id}")->json('data.cod_payout');
        $this->assertSame('paid', $paid['status']);
        $this->assertNotNull($paid['paid_out_at']);

        $none = $this->deliver($this->jobPayload(['user_id' => $sender->id, 'payment_method' => 'cash']));
        $this->assertNull($this->getJson("/api/v1/courier/orders/{$none->id}")->json('data.cod_payout'));
    }
}
