<?php

namespace Tests\Feature\Courier;

use App\Jobs\Notifications\SendPushNotification;
use App\Models\Payment\DriverWallet;
use App\Models\Payment\UserWalletHistory;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierDispute;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Services\CourierOrderService;
use Modules\Courier\Services\CourierPoolService;
use Modules\Courier\Services\CourierStopService;
use Modules\Courier\Services\CourierZoneResolver;

class CourierDisputeTest extends CourierTestCase
{
    private const ZONE = '11111111-1111-1111-1111-111111111111';

    protected function setUp(): void
    {
        parent::setUp();
        Bus::fake([SendPushNotification::class]);
        Storage::fake('public');
        putenv('APP_FOR=testing');
        $_ENV['APP_FOR'] = $_SERVER['APP_FOR'] = 'testing';
        $this->setting('courier-delivery-addon', '1');
        $this->setting('food_cod_outstanding_limit', '1000');
        \DB::table('zones')->insert(['id' => self::ZONE, 'name' => 'Central', 'active' => true]);
        $this->seedPricing();
        $this->app->instance(CourierZoneResolver::class, new class extends CourierZoneResolver {
            public function zoneIdFor(float $lat, float $lng): ?string
            {
                return '11111111-1111-1111-1111-111111111111';
            }
        });
        \Schema::table('users', function ($t) {
            $t->decimal('rating', 4, 2)->default(0);
            $t->decimal('rating_total', 10, 2)->default(0);
            $t->integer('no_of_ratings')->default(0);
            $t->timestamp('created_at')->nullable();
            $t->timestamp('updated_at')->nullable();
        });
    }

    private function delivered(User $customer, string $method = 'cash'): CourierOrder
    {
        $order = app(CourierOrderService::class)->create($this->jobPayload() + ['user_id' => $customer->id, 'payment_method' => $method]);
        $driver = $this->makeDriver();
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

    private function photo(string $name = 'dent.jpg'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 200, 200);
    }

    private function report(CourierOrder $order, array $body = [], array $photos = [])
    {
        return $this->post("/api/v1/courier/orders/{$order->id}/dispute", $body + ['reason' => 'not_received'] + ($photos ? ['photos' => $photos] : []), ['Accept' => 'application/json']);
    }

    private function events(): array
    {
        return Bus::dispatched(SendPushNotification::class)->map(fn ($j) => (function () { return $this->data['event'] ?? null; })->call($j))->all();
    }

    public function test_the_reasons_and_limits_come_from_the_server(): void
    {
        Sanctum::actingAs($this->makeCustomer());

        $data = $this->getJson('/api/v1/courier/dispute-reasons')->assertOk()->json('data');

        $this->assertTrue($data['enabled']);
        $this->assertSame(7, $data['window_days']);
        $this->assertSame(4, $data['max_photos']);
        $byCode = collect($data['reasons'])->keyBy('code');
        $this->assertTrue($byCode['damaged']['photos_required']);
        $this->assertFalse($byCode['not_received']['photos_required']);
        $this->assertTrue($byCode['other']['note_required']);
    }

    public function test_a_delivered_job_can_be_reported_and_the_report_shows_on_the_order(): void
    {
        $user = $this->makeCustomer();
        $order = $this->delivered($user);
        Sanctum::actingAs($user);

        $before = $this->getJson("/api/v1/courier/orders/{$order->id}")->json('data.dispute');
        $this->assertTrue($before['can_report']);
        $this->assertNotNull($before['report_until']);
        $this->assertNull($before['report']);

        $this->report($order, ['reason' => 'not_received', 'note' => 'Recipient says nothing came'])->assertOk()
            ->assertJsonPath('data.dispute.can_report', false)
            ->assertJsonPath('data.dispute.report.status', 'open')
            ->assertJsonPath('data.dispute.report.reason_code', 'not_received');

        $dispute = CourierDispute::query()->firstOrFail();
        $this->assertSame($order->claimed_by_driver_id, $dispute->driver_id);
        $this->assertEquals($order->total_price, $dispute->amount_requested_max);
    }

    public function test_damaged_needs_a_photo_and_the_photos_are_kept(): void
    {
        $user = $this->makeCustomer();
        $order = $this->delivered($user);
        Sanctum::actingAs($user);

        $this->report($order, ['reason' => 'damaged'])->assertStatus(422)->assertJsonPath('error_code', 'dispute_photos_required');
        $this->assertSame(0, CourierDispute::query()->count());

        $res = $this->report($order, ['reason' => 'damaged'], [$this->photo('a.jpg'), $this->photo('b.jpg')])->assertOk();

        $this->assertCount(2, $res->json('data.dispute.report.photos'));
        $paths = CourierDispute::query()->first()->photos;
        $this->assertCount(2, $paths);
        Storage::disk('public')->assertExists($paths[0]);
    }

    public function test_other_needs_a_note_and_there_is_a_photo_limit_and_unknown_reasons_are_refused(): void
    {
        $user = $this->makeCustomer();
        $order = $this->delivered($user);
        Sanctum::actingAs($user);

        $this->report($order, ['reason' => 'other'])->assertStatus(422)->assertJsonPath('error_code', 'dispute_note_required');
        $this->report($order, ['reason' => 'bogus'])->assertStatus(422)->assertJsonPath('error_code', 'invalid_dispute_reason');
        $this->report($order, ['reason' => 'damaged'], array_map(fn ($i) => $this->photo("p$i.jpg"), range(1, 5)))->assertStatus(422);
        $this->assertSame(0, CourierDispute::query()->count());
    }

    public function test_one_report_per_job(): void
    {
        $user = $this->makeCustomer();
        $order = $this->delivered($user);
        Sanctum::actingAs($user);
        $this->report($order)->assertOk();

        $this->report($order)->assertStatus(409)->assertJsonPath('error_code', 'dispute_exists');
        $this->assertSame(1, CourierDispute::query()->count());
    }

    public function test_only_delivered_jobs_of_the_customer_within_the_window_can_be_reported(): void
    {
        $user = $this->makeCustomer();
        $other = $this->makeCustomer(0, 'Other');
        $order = $this->delivered($user);

        // someone else's job is not visible
        Sanctum::actingAs($other);
        $this->report($order)->assertStatus(404);

        Sanctum::actingAs($user);
        // not delivered yet
        $open = app(CourierOrderService::class)->create($this->jobPayload() + ['user_id' => $user->id, 'payment_method' => 'cash']);
        $this->report($open)->assertStatus(422)->assertJsonPath('error_code', 'dispute_not_allowed');

        // too late
        \DB::table('courier_stops')->where('courier_order_id', $order->id)->update(['completed_at' => now()->subDays(8)]);
        $this->report($order)->assertStatus(422)->assertJsonPath('error_code', 'dispute_not_allowed');
        $this->assertFalse($this->getJson("/api/v1/courier/orders/{$order->id}")->json('data.dispute.can_report'));

        // the window is a setting
        $this->setting('courier_dispute_window_days', '30');
        $this->report($order)->assertOk();
    }

    public function test_it_can_be_switched_off(): void
    {
        $user = $this->makeCustomer();
        $order = $this->delivered($user);
        Sanctum::actingAs($user);
        $this->setting('courier_dispute_enabled', '0');

        $this->report($order)->assertStatus(422)->assertJsonPath('error_code', 'dispute_not_allowed');
        $this->assertFalse($this->getJson("/api/v1/courier/orders/{$order->id}")->json('data.dispute.can_report'));
    }

    // ---- the admin's decision ---------------------------------------------------------------

    private function open(string $method = 'cash', string $reason = 'not_received'): array
    {
        $user = $this->makeCustomer(0);
        $order = $this->delivered($user, $method === 'wallet' ? 'cash' : $method);
        Sanctum::actingAs($user);
        $this->report($order, ['reason' => $reason, 'note' => 'x'], $reason === 'damaged' ? [$this->photo()] : [])->assertOk();

        return [$user, $order, CourierDispute::query()->latest('id')->first()];
    }

    private function service(): \Modules\Courier\Services\CourierDisputeService
    {
        return app(\Modules\Courier\Services\CourierDisputeService::class);
    }

    public function test_approving_credits_the_customers_wallet_with_a_history_row(): void
    {
        [$user, $order, $dispute] = $this->open();

        $this->service()->approve($dispute, 40, false, 'Sorry about that', 7);

        $fresh = $dispute->fresh();
        $this->assertSame('approved', $fresh->status);
        $this->assertEquals(40, $fresh->resolution_amount);
        $this->assertSame(7, (int) $fresh->resolved_by);
        $this->assertNotNull($fresh->resolved_at);
        $this->assertEquals(40, $this->walletBalance($user->id));
        $this->assertSame($order->id, UserWalletHistory::query()->where('remarks', 'courier_dispute_refund')->value('transaction_id'));
    }

    public function test_a_second_decision_is_refused_and_pays_nothing_more(): void
    {
        [$user, $order, $dispute] = $this->open();
        $this->service()->approve($dispute, 40, false, 'ok', 1);

        try {
            $this->service()->approve($dispute->fresh(), 40, false, null, 1);
            $this->fail('already decided');
        } catch (\Modules\Courier\Exceptions\CourierException $e) {
            $this->assertSame('dispute_closed', $e->errorCode);
        }
        try {
            $this->service()->reject($dispute->fresh(), 'no', 1);
            $this->fail('already decided');
        } catch (\Modules\Courier\Exceptions\CourierException $e) {
            $this->assertSame('dispute_closed', $e->errorCode);
        }

        $this->assertEquals(40, $this->walletBalance($user->id));
        $this->assertSame(1, UserWalletHistory::query()->where('remarks', 'courier_dispute_refund')->count());
    }

    public function test_the_refund_must_be_positive_and_no_more_than_the_job_cost(): void
    {
        [$user, $order, $dispute] = $this->open();

        foreach ([0, -5, (float) $order->total_price + 1] as $bad) {
            try {
                $this->service()->approve($dispute, $bad, false, null, 1);
                $this->fail("$bad should be refused");
            } catch (\Modules\Courier\Exceptions\CourierException $e) {
                $this->assertSame('invalid_refund_amount', $e->errorCode);
            }
        }
        $this->assertSame('open', $dispute->fresh()->status);
        $this->assertEquals(0, $this->walletBalance($user->id));

        $this->service()->approve($dispute, (float) $order->total_price, false, null, 1); // the whole fare is fine
        $this->assertEquals($order->total_price, $this->walletBalance($user->id));
    }

    public function test_a_partly_refunded_job_can_only_be_refunded_for_the_rest(): void
    {
        [$user, $order, $dispute] = $this->open();
        CourierOrder::whereKey($order->id)->update(['partial_refund_status' => 'paid', 'partial_refund_amount' => 30]);

        try {
            $this->service()->approve($dispute, (float) $order->total_price, false, null, 1);
            $this->fail('more than is left');
        } catch (\Modules\Courier\Exceptions\CourierException $e) {
            $this->assertSame('invalid_refund_amount', $e->errorCode);
        }
        $this->service()->approve($dispute, (float) $order->total_price - 30, false, null, 1);
        $this->assertEqualsWithDelta((float) $order->total_price - 30, $this->walletBalance($user->id), 0.01);
    }

    public function test_the_platform_bears_it_unless_the_driver_is_charged(): void
    {
        [$user, $order, $dispute] = $this->open();
        $driver = \App\Models\Admin\Driver::query()->find($order->claimed_by_driver_id);
        $before = (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance');

        $this->service()->approve($dispute, 25, false, null, 1);

        $this->assertEquals($before, (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance'));
        $this->assertFalse((bool) $dispute->fresh()->driver_charged);
    }

    public function test_charging_the_driver_needs_the_setting_and_debits_once(): void
    {
        [$user, $order, $dispute] = $this->open();
        $driver = \App\Models\Admin\Driver::query()->find($order->claimed_by_driver_id);

        try {
            $this->service()->approve($dispute, 25, true, null, 1);
            $this->fail('switched off');
        } catch (\Modules\Courier\Exceptions\CourierException $e) {
            $this->assertSame('driver_charge_disabled', $e->errorCode);
        }
        $this->assertEquals(0, $this->walletBalance($user->id), 'nothing happened');

        $this->setting('courier_dispute_charge_driver', '1');
        $before = (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance');
        $this->service()->approve($dispute, 25, true, null, 1);

        $this->assertEqualsWithDelta($before - 25, (float) DriverWallet::query()->where('user_id', $driver->id)->value('amount_balance'), 0.01);
        $this->assertTrue((bool) $dispute->fresh()->driver_charged);
        $this->assertEquals(25, $this->walletBalance($user->id));
    }

    public function test_declining_needs_a_reason_and_pays_nothing(): void
    {
        [$user, $order, $dispute] = $this->open();

        try {
            $this->service()->reject($dispute, '  ', 1);
            $this->fail('a reason is required');
        } catch (\Modules\Courier\Exceptions\CourierException $e) {
            $this->assertSame('admin_note_required', $e->errorCode);
        }

        $this->service()->reject($dispute, 'The photo shows the box intact.', 1);

        $this->assertSame('rejected', $dispute->fresh()->status);
        $this->assertEquals(0, $this->walletBalance($user->id));
        Sanctum::actingAs($user);
        $report = $this->getJson("/api/v1/courier/orders/{$order->id}")->json('data.dispute.report');
        $this->assertSame('rejected', $report['status']);
        $this->assertSame('The photo shows the box intact.', $report['admin_note']);
        $this->assertSame(0.0, (float) $report['refunded']);
    }

    public function test_the_customer_is_told_the_outcome(): void
    {
        [$user, $order, $dispute] = $this->open();
        \DB::table('users')->where('id', $user->id)->update(['fcm_token' => 'tok']);
        Bus::fake([SendPushNotification::class]);

        $this->service()->approve($dispute, 25, false, null, 1);

        $this->assertContains('dispute_approved', $this->events());
    }

    public function test_the_customer_sees_the_outcome_and_the_refund(): void
    {
        [$user, $order, $dispute] = $this->open();
        $this->service()->approve($dispute, 25, false, 'Sorry about that', 1);
        Sanctum::actingAs($user);

        $report = $this->getJson("/api/v1/courier/orders/{$order->id}")->json('data.dispute.report');

        $this->assertSame('approved', $report['status']);
        $this->assertEquals(25, $report['refunded']);
        $this->assertSame('Sorry about that', $report['admin_note']);
    }

    // ---- the admin page ---------------------------------------------------------------------

    public function test_the_admin_page_lists_reports_and_decides_them(): void
    {
        $admin = $this->makeCustomer(0, 'Admin');
        [$user, $order, $dispute] = $this->open();

        // The page's own data (rendered by the controller, without the site-wide layout props).
        $request = \Illuminate\Http\Request::create('/courier/admin/disputes', 'GET');
        $page = app(\Modules\Courier\Http\Controllers\Admin\CourierDisputeController::class)->index($request);
        $props = (new \ReflectionProperty($page, 'props'))->getValue($page);
        $this->assertSame('courier/admin/disputes/index', (new \ReflectionProperty($page, 'component'))->getValue($page));
        $this->assertSame(1, $props['disputes']['total']);
        $this->assertSame('not_received', $props['disputes']['data'][0]['reason_code']);
        $this->assertSame($order->order_no, $props['disputes']['data'][0]['order_no']);
        $this->assertSame(1, (int) $props['counts']['open']);

        $this->withoutMiddleware();
        Sanctum::actingAs($admin);
        $this->postJson("/courier/admin/disputes/{$dispute->id}/reject", ['admin_note' => ''])->assertStatus(422);
        $this->postJson("/courier/admin/disputes/{$dispute->id}/approve", ['amount' => 20])->assertOk()->assertJsonPath('status', 'approved');
        $this->postJson("/courier/admin/disputes/{$dispute->id}/approve", ['amount' => 20])->assertStatus(409)->assertJsonPath('error_code', 'dispute_closed');
        $this->assertEquals(20, $this->walletBalance($user->id));
    }
}
