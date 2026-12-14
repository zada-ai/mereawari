<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceAdminAction;
use Modules\Ecommerce\Models\EcommerceSellerLedgerEntry;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Models\EcommerceSubOrder;
use Modules\Ecommerce\Services\EcommerceHealthService;

/**
 * The safety net: the health checks (each finding, and which ones --fix repairs), the rate limits, upload hardening,
 * orphan-photo cleanup and the admin audit trail.
 */
class HealthAndLimitsTest extends EcommerceReturnTestCase
{
    private function health(): EcommerceHealthService
    {
        return app(EcommerceHealthService::class);
    }

    /** @return array<string, array<string, mixed>> */
    private function codes(?array $report = null): array
    {
        return collect(($report ?? $this->health()->run())['findings'])->keyBy('code')->all();
    }

    private function admin(): void
    {
        $admin = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Admin']));
        Sanctum::actingAs($admin);
        $this->withoutMiddleware();
    }

    // ------------------------------------------------------------------ health

    public function test_a_healthy_marketplace_reports_nothing(): void
    {
        $this->delivered();
        $report = $this->health()->run();

        $this->assertTrue($report['ok'], json_encode($report['findings']));
        $this->assertSame($report, $this->health()->last());
    }

    public function test_a_packed_order_without_a_courier_job_is_found_and_fixed(): void
    {
        \App\Models\Setting::query()->updateOrCreate(['name' => 'ecommerce_use_courier'], ['value' => '0']);
        $sub = $this->packed('cod');
        \App\Models\Setting::query()->where('name', 'ecommerce_use_courier')->update(['value' => '1']);
        DB::table('ecommerce_sub_orders')->where('id', $sub->id)->update(['packed_at' => now()->subMinutes(30)]);

        $found = $this->codes()['packed_without_courier_job'];
        $this->assertSame([$sub->id], $found['samples']);
        $this->assertTrue($found['fixable']);

        $result = $this->health()->fix();
        $this->assertSame(1, $result['fixed']['courier_jobs_started']);
        $this->assertArrayNotHasKey('packed_without_courier_job', $this->codes($result['report']));
        $this->assertSame('awaiting_courier', $sub->fresh()->status->value);
    }

    public function test_a_share_nobody_collects_is_flagged_for_a_person(): void
    {
        $sub = $this->packed('wallet');
        DB::table('courier_orders')->where('id', $sub->fresh()->courier_order_id)->update(['pool_expires_at' => now()->subMinute()]);
        app(\Modules\Courier\Services\CourierPoolService::class)->expireStale();

        $found = $this->codes()['shares_waiting_for_courier'];
        $this->assertFalse($found['fixable']);
        $this->assertSame('critical', $found['severity']);
    }

    public function test_stock_reservation_drift_is_found_and_recounted(): void
    {
        $order = $this->place('cod', 2);   // placed: 2 units are legitimately held
        $variant = $this->variant();
        $this->assertSame(2, (int) $variant->fresh()->reserved_qty);
        $this->assertTrue($this->health()->run()['ok']);

        // Confirmed but not yet packed still holds the stock; packing consumes it.
        app(\Modules\Ecommerce\Services\EcommerceOrderService::class)->confirm($order->subOrders[0]->id, $this->seller->id);
        $this->assertTrue($this->health()->run()['ok'], 'a confirmed share still explains its reservation');

        DB::table('ecommerce_product_variants')->where('id', $variant->id)->update(['reserved_qty' => 7]);
        $found = $this->codes()['stock_reservation_drift'];
        $this->assertSame([$variant->id], $found['samples']);
        $this->assertSame(['reserved' => 7, 'expected' => 2], $found['detail'][$variant->id]);

        $result = $this->health()->fix();
        $this->assertSame(1, $result['fixed']['reservations_recounted']);
        $this->assertSame(2, (int) $variant->fresh()->reserved_qty);
        $this->assertTrue($result['report']['ok']);
    }

    public function test_a_delivered_share_with_no_earnings_credit_is_found_and_credited(): void
    {
        $sub = $this->delivered();
        DB::table('ecommerce_seller_ledger')->delete();

        $this->assertSame([$sub->id], $this->codes()['delivered_without_sale_credit']['samples']);
        $result = $this->health()->fix();
        $this->assertSame(1, $result['fixed']['sale_credits_posted']);
        $this->assertSame(1, EcommerceSellerLedgerEntry::query()->where('type', 'sale')->count());
        $this->assertTrue($result['report']['ok']);
    }

    public function test_money_that_does_not_add_up_is_reported_but_never_auto_fixed(): void
    {
        $sub = $this->delivered();
        DB::table('ecommerce_orders')->where('id', $sub->ecommerce_order_id)->update(['refunded_total' => 50]);
        DB::table('ecommerce_seller_ledger')->where('type', 'sale')->update(['amount' => 1.0]);

        $codes = $this->codes();
        $this->assertFalse($codes['refund_totals_mismatch']['fixable']);
        $this->assertFalse($codes['sale_credit_differs_from_seller_net']['fixable']);
        $before = DB::table('ecommerce_seller_ledger')->sum('amount');
        $this->health()->fix();
        $this->assertEquals($before, DB::table('ecommerce_seller_ledger')->sum('amount'));
    }

    public function test_returns_stuck_or_waiting_for_support_and_old_payouts_are_flagged(): void
    {
        $sub = $this->delivered();
        $r = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'defective', null, ['p.jpg'])['return'];
        DB::table('courier_orders')->where('id', $r->fresh()->courier_order_id)->update(['pool_expires_at' => now()->subMinute()]);
        app(\Modules\Courier\Services\CourierPoolService::class)->expireStale();
        $this->assertSame([$r->id], $this->codes()['returns_stuck_in_transit']['samples']);

        DB::table('ecommerce_return_requests')->where('id', $r->id)->update(['status' => 'disputed', 'dispute_by' => 'seller', 'updated_at' => now()->subDays(2)]);
        $this->assertArrayHasKey('returns_waiting_for_support', $this->codes());

        DB::table('ecommerce_seller_payouts')->insert(['payout_no' => 'PO1', 'ecommerce_store_id' => $this->seller->id, 'amount' => 10, 'entry_count' => 1, 'status' => 'pending', 'created_at' => now()->subDays(20), 'updated_at' => now()]);
        $this->assertArrayHasKey('payouts_waiting_too_long', $this->codes());
    }

    public function test_the_command_exits_with_failure_on_a_critical_finding_and_the_admin_dashboard_shows_it(): void
    {
        $this->delivered();
        $this->artisan('ecommerce:health')->assertSuccessful();

        DB::table('ecommerce_seller_ledger')->delete();
        $this->artisan('ecommerce:health')->assertFailed();
        $this->artisan('ecommerce:health', ['--fix' => true])->assertSuccessful();

        DB::table('ecommerce_seller_ledger')->delete();
        $this->artisan('ecommerce:health')->assertFailed();
        $this->admin();
        $dash = $this->getJson('/ecommerce/admin/dashboard/stats')->assertOk()->json('dashboard');
        $this->assertFalse($dash['health']['ok']);
        $this->assertSame('delivered_without_sale_credit', $dash['health']['findings'][0]['code']);
        $this->assertSame(1, $dash['operations']['orders_today']);
    }

    // ------------------------------------------------------------------ rate limits

    public function test_placing_orders_is_limited_per_customer_and_does_not_leak_to_others(): void
    {
        Sanctum::actingAs($this->user);
        for ($i = 0; $i < 10; $i++) {
            $this->postJson('/api/v1/ecommerce/checkout', [])->assertStatus(422);   // refused by validation, still counted
        }
        $this->postJson('/api/v1/ecommerce/checkout', [])->assertStatus(429);

        $other = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Eve', 'mobile' => '7']));
        Sanctum::actingAs($other);
        $this->postJson('/api/v1/ecommerce/checkout', [])->assertStatus(422);
    }

    public function test_return_requests_are_limited_and_search_is_limited_per_ip(): void
    {
        $sub = $this->delivered();
        Sanctum::actingAs($this->user);
        for ($i = 0; $i < 6; $i++) {
            $this->postJson("/api/v1/ecommerce/sub-orders/{$sub->id}/returns", [])->assertStatus(422);
        }
        $this->postJson("/api/v1/ecommerce/sub-orders/{$sub->id}/returns", [])->assertStatus(429);

        RateLimiter::clear('x');
        $headers = ['X-Ecommerce-Lat' => '12.97', 'X-Ecommerce-Lng' => '77.59'];
        $hit = 0;
        for ($i = 0; $i < 95; $i++) {
            if ($this->withHeaders($headers)->getJson('/api/v1/ecommerce/products/suggest?q=te')->status() === 429) {
                $hit++;
            }
        }
        $this->assertGreaterThan(0, $hit, 'a script hammering search is slowed down');
    }

    public function test_guessing_seller_passwords_is_blocked(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/ecommerce/store/login', ['email' => 'seller@x.test', 'password' => 'nope'.$i]);
        }
        $this->postJson('/api/v1/ecommerce/store/login', ['email' => 'seller@x.test', 'password' => 'again'])->assertStatus(429);
    }

    // ------------------------------------------------------------------ uploads

    public function test_return_photos_must_be_real_photos_and_are_stored_under_a_safe_name(): void
    {
        Storage::fake('local');
        $sub = $this->delivered();
        Sanctum::actingAs($this->user);
        $url = "/api/v1/ecommerce/sub-orders/{$sub->id}/returns";
        $body = ['reason' => 'damaged', 'items' => [['item_id' => $this->teeItem, 'quantity' => 1]]];

        $this->post($url, $body + ['photos' => [UploadedFile::fake()->create('shell.php', 10, 'application/x-php')]], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post($url, $body + ['photos' => [UploadedFile::fake()->createWithContent('x.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>1</script></svg>')]], ['Accept' => 'application/json'])->assertStatus(422);
        $this->post($url, $body + ['photos' => [UploadedFile::fake()->create('big.jpg', 6000, 'image/jpeg')]], ['Accept' => 'application/json'])->assertStatus(422);

        $ok = $this->post($url, $body + ['photos' => [UploadedFile::fake()->image('evil.php.jpg')]], ['Accept' => 'application/json'])->assertCreated()->json('data.photos.0');
        $name = basename(parse_url($ok, PHP_URL_PATH));
        $this->assertMatchesRegularExpression('/^[0-9a-f-]{36}\.(jpg|png|webp)$/', $name);
        Storage::disk('local')->assertExists('uploads/ecommerce/returns/'.$name);
        $this->assertStringContainsString('/storage/uploads/ecommerce/returns/', $ok, 'the stored path is the one the URL serves');
    }

    public function test_the_stored_extension_comes_from_the_file_content_not_its_name(): void
    {
        Storage::fake('local');
        ob_start();
        $img = imagecreatetruecolor(8, 8);
        imagejpeg($img);
        $jpeg = ob_get_clean();

        $path = tempnam(sys_get_temp_dir(), 'up');
        file_put_contents($path, $jpeg);
        // A real upload (not the test fake, which trusts the name): a JPEG the client calls .png.
        $name = \Modules\Ecommerce\Services\EcommerceUpload::store(new UploadedFile($path, 'holiday.png', 'image/png', null, true), 'uploads/ecommerce/returns');
        @unlink($path);

        $this->assertStringEndsWith('.jpg', $name);
    }

    public function test_a_product_image_cannot_keep_a_script_extension(): void
    {
        Storage::fake('local');
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $this->seller->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($this->seller->user_id));
        $productId = $this->variant()->ecommerce_product_id;

        $this->post("/api/v1/ecommerce/store/catalog/products/{$productId}/images", ['image' => UploadedFile::fake()->image('a.php')], ['Accept' => 'application/json'])->assertStatus(422);
        $res = $this->post("/api/v1/ecommerce/store/catalog/products/{$productId}/images", ['image' => UploadedFile::fake()->image('ok.png')], ['Accept' => 'application/json']);
        $res->assertStatus(201);
        $this->assertStringEndsWith('.png', $res->json('data.url'));
    }

    public function test_pruning_removes_only_old_unreferenced_return_photos(): void
    {
        Storage::fake('local');
        $disk = Storage::disk('local');
        $disk->put('uploads/ecommerce/returns/used.jpg', 'x');
        $disk->put('uploads/ecommerce/returns/orphan-old.jpg', 'x');
        $disk->put('uploads/ecommerce/returns/orphan-new.jpg', 'x');
        touch($disk->path('uploads/ecommerce/returns/used.jpg'), time() - 5 * 86400);
        touch($disk->path('uploads/ecommerce/returns/orphan-old.jpg'), time() - 5 * 86400);

        $sub = $this->delivered();
        $r = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'defective', null, ['used.jpg'])['return'];

        $this->artisan('ecommerce:prune', ['--dry-run' => true])->expectsOutputToContain('Would delete 1')->assertSuccessful();
        $disk->assertExists('uploads/ecommerce/returns/orphan-old.jpg');
        $this->artisan('ecommerce:prune')->assertSuccessful();
        $disk->assertMissing('uploads/ecommerce/returns/orphan-old.jpg');
        $disk->assertExists('uploads/ecommerce/returns/used.jpg');
        $disk->assertExists('uploads/ecommerce/returns/orphan-new.jpg');
        $this->assertNotNull($r);
    }

    // ------------------------------------------------------------------ audit trail

    public function test_admin_decisions_leave_a_trail_with_who_why_and_the_money(): void
    {
        $sub = $this->packed('wallet', 2);
        $this->admin();
        $adminId = (int) auth()->id();

        $this->postJson("/ecommerce/admin/orders/{$sub->id}/cancel", ['reason' => 'Seller closed down'])->assertOk();
        $row = EcommerceAdminAction::query()->where('subject_type', 'sub_order')->where('subject_id', (string) $sub->id)->sole();
        $this->assertSame('cancel', $row->action);
        $this->assertSame('Seller closed down', $row->note);
        $this->assertSame($adminId, $row->admin_id);
        $this->assertEquals((float) $sub->total, $row->meta['refunded']);
        $this->assertSame($this->seller->id, $row->ecommerce_store_id);

        $this->postJson("/ecommerce/admin/payouts/sellers/{$this->seller->id}/adjust", ['amount' => -5, 'note' => 'Packaging', 'key' => 'k'])->assertOk();
        $this->postJson("/ecommerce/admin/payouts/sellers/{$this->seller->id}/withhold", ['reason' => 'Review'])->assertOk();
        $this->assertSame(['adjust', 'withhold'], EcommerceAdminAction::query()->whereIn('action', ['adjust', 'withhold'])->orderBy('id')->pluck('action')->all());
        $this->assertCount(1, \Modules\Ecommerce\Services\EcommerceAdminAudit::for('sub_order', $sub->id));
    }

    public function test_a_failed_decision_leaves_no_trail(): void
    {
        $sub = $this->packed('wallet', 2);
        $this->admin();
        $this->postJson("/ecommerce/admin/orders/{$sub->id}/cancel", [])->assertStatus(422);
        $this->assertSame(0, EcommerceAdminAction::query()->count());
    }

    public function test_the_scenario_command_refuses_anything_that_is_not_a_scratch_database(): void
    {
        $this->artisan('ecommerce:scenario')->expectsOutputToContain('Refusing to run')->assertExitCode(2);
        $this->assertSame(0, DB::table('ecommerce_orders')->count(), 'nothing was written');
    }
}
