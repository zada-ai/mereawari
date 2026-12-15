<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceStoreOwner;
use Modules\Ecommerce\Services\EcommerceStorePayoutMethodService;

/**
 * The admin Returns and Payouts endpoints, and the seller's earnings API.
 */
class ReturnsAdminAndEarningsTest extends EcommerceReturnTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        \App\Models\Setting::query()->updateOrCreate(['name' => 'ecommerce_minimum_payout_amount'], ['value' => '100']);
        $this->app->bind(EcommerceStorePayoutMethodService::class, fn () => new class extends EcommerceStorePayoutMethodService {
            public function __construct()
            {
            }

            public function storeHasValidPayoutAccount(EcommerceStore $store): bool
            {
                return true;
            }

            public function buildSnapshot(EcommerceStore $store): ?array
            {
                return ['method_name' => 'Bank', 'fields' => [['name' => 'account', 'value' => '123']]];
            }
        });
    }

    private function admin(): void
    {
        $admin = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Admin']));
        Sanctum::actingAs($admin);
        $this->withoutMiddleware();
    }

    private function seller(): void
    {
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $this->seller->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($this->seller->user_id));
    }

    public function test_the_admin_returns_queue_lists_what_needs_attention_and_applies_decisions(): void
    {
        $sub = $this->delivered();
        $mind = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'changed_mind', null, [])['return'];
        $this->returns()->sellerReject($mind->id, $this->seller->id, 'Worn');
        $this->returns()->appeal($this->user, $mind->id, 'Never worn');
        $this->admin();

        $rows = $this->getJson('/ecommerce/admin/returns/list?status=needs_attention')->assertOk()->json('data');
        $this->assertCount(1, $rows);
        $this->assertSame('disputed', $rows[0]['status']);
        $this->assertSame('customer', $rows[0]['dispute_by']);
        $this->assertTrue($rows[0]['can_decide']);

        $this->postJson("/ecommerce/admin/returns/{$mind->id}/decide", ['decision' => 'approve'])->assertStatus(422);
        $this->postJson("/ecommerce/admin/returns/{$mind->id}/decide", ['decision' => 'approve', 'fault' => 'platform', 'note' => 'Customer is right'])
            ->assertOk()->assertJsonPath('status', 'approved');
        $this->assertSame('platform', $mind->fresh()->fault);
        $this->assertEquals(0.0, $mind->fresh()->return_shipping_charge);
        $this->postJson("/ecommerce/admin/returns/{$mind->id}/decide", ['decision' => 'reject', 'note' => 'again'])->assertStatus(409);
        $this->assertCount(0, $this->getJson('/ecommerce/admin/returns/list?status=needs_attention')->json('data'));
    }

    public function test_the_admin_can_offer_a_stuck_pickup_again(): void
    {
        $sub = $this->delivered();
        $r = $this->returns()->request($this->user, $sub->id, $this->lines(1), 'defective', null, ['p.jpg'])['return'];
        DB::table('courier_orders')->where('id', $r->fresh()->courier_order_id)->update(['pool_expires_at' => now()->subMinute()]);
        app(\Modules\Courier\Services\CourierPoolService::class)->expireStale();
        $this->admin();

        $row = $this->getJson('/ecommerce/admin/returns/list?status=needs_attention')->json('data.0');
        $this->assertTrue($row['can_retry_pickup']);
        $this->postJson("/ecommerce/admin/returns/{$r->id}/retry-pickup")->assertOk();
        $this->assertNull($r->fresh()->pickup_unavailable_at);
    }

    public function test_the_admin_payout_endpoints_build_pay_cancel_withhold_and_adjust(): void
    {
        $sub = $this->delivered();
        DB::table('ecommerce_seller_ledger')->update(['available_at' => now()->subDay()]);
        $this->admin();

        $bal = $this->getJson('/ecommerce/admin/payouts/balances')->assertOk()->json('data.0');
        $this->assertEquals($sub->seller_net, $bal['available']);

        $this->postJson("/ecommerce/admin/payouts/sellers/{$this->seller->id}/withhold", ['reason' => 'x'])->assertStatus(422);
        $this->postJson("/ecommerce/admin/payouts/sellers/{$this->seller->id}/withhold", ['reason' => 'Fraud review'])->assertOk();
        $this->postJson('/ecommerce/admin/payouts/build')->assertOk()->assertJsonPath('built', 0);
        $this->postJson("/ecommerce/admin/payouts/sellers/{$this->seller->id}/resume")->assertOk();

        $this->postJson("/ecommerce/admin/payouts/sellers/{$this->seller->id}/adjust", ['amount' => -10, 'note' => 'Packaging', 'key' => 'k1'])->assertOk()->assertJsonPath('posted', true);
        $this->postJson("/ecommerce/admin/payouts/sellers/{$this->seller->id}/adjust", ['amount' => -10, 'note' => 'Packaging', 'key' => 'k1'])->assertOk()->assertJsonPath('posted', false);

        $this->postJson('/ecommerce/admin/payouts/build')->assertOk()->assertJsonPath('built', 1);
        $batch = $this->getJson('/ecommerce/admin/payouts/list?status=pending')->json('data.0');
        $this->assertEquals(round($sub->seller_net - 10, 2), $batch['amount']);
        $this->assertStringContainsString('Bank', $batch['account']);

        $this->postJson("/ecommerce/admin/payouts/{$batch['id']}/paid", [])->assertStatus(422);
        $this->postJson("/ecommerce/admin/payouts/{$batch['id']}/paid", ['reference' => 'UTR9'])->assertOk()->assertJsonPath('status', 'paid');
        $this->postJson("/ecommerce/admin/payouts/{$batch['id']}/paid", ['reference' => 'UTR10'])->assertStatus(409);
        $this->postJson("/ecommerce/admin/payouts/{$batch['id']}/cancel")->assertStatus(409);
    }

    public function test_the_seller_sees_balances_ledger_lines_and_payouts_only_for_their_own_store(): void
    {
        $sub = $this->delivered();
        DB::table('ecommerce_seller_ledger')->update(['available_at' => now()->subDay()]);
        $this->seller();

        $e = $this->getJson('/api/v1/ecommerce/store/earnings')->assertOk()->json('data');
        $this->assertEquals($sub->seller_net, $e['summary']['available']);
        $this->assertSame(3, $e['hold_days']);
        $this->assertSame('payable', $e['entries'][0]['status']);
        $this->assertSame('sale', $e['entries'][0]['type']);

        app(\Modules\Ecommerce\Services\EcommercePayoutService::class)->build($this->seller->id);
        $e = $this->getJson('/api/v1/ecommerce/store/earnings')->json('data');
        $this->assertSame('in_payout', $e['entries'][0]['status']);
        $p = $this->getJson('/api/v1/ecommerce/store/payouts')->assertOk()->json('data.0');
        $this->assertSame('pending', $p['status']);
        $this->assertNull($p['reference_no']);
    }

    public function test_another_seller_sees_none_of_it(): void
    {
        $this->delivered();
        DB::table('ecommerce_seller_ledger')->update(['available_at' => now()->subDay()]);
        app(\Modules\Ecommerce\Services\EcommercePayoutService::class)->build($this->seller->id);

        $other = $this->makeSeller('Two', self::ZONE_A);
        EcommerceStoreOwner::query()->firstOrCreate(['user_id' => $other->user_id], ['approve' => true, 'active' => true, 'status' => 'approved']);
        Sanctum::actingAs(\App\Models\User::query()->findOrFail($other->user_id));

        $this->assertSame(0.0, (float) $this->getJson('/api/v1/ecommerce/store/earnings')->json('data.summary.balance'));
        $this->getJson('/api/v1/ecommerce/store/payouts')->assertOk()->assertJsonCount(0, 'data');
    }
}
