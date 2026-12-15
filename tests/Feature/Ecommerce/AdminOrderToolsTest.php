<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Courier\Models\CourierOrder;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Services\EcommerceCourierService;

/**
 * The admin order page (one place for money, courier, returns, history and admin actions) and writing off a lost parcel.
 */
class AdminOrderToolsTest extends EcommerceReturnTestCase
{
    private function admin(): void
    {
        $admin = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Admin']));
        Sanctum::actingAs($admin);
        $this->withoutMiddleware();
    }

    private function code(callable $fn): ?string
    {
        try {
            $fn();
        } catch (EcommerceOrderException $e) {
            return $e->errorCode;
        }

        return null;
    }

    public function test_a_lost_parcel_refunds_everything_sends_nothing_back_and_credits_the_seller_nothing(): void
    {
        $sub = $this->packed('wallet', 2);
        $driver = $this->makeDriver();
        $this->claimAndPickUp($sub, $driver);
        $this->assertSame('out_for_delivery', $sub->fresh()->status->value);
        $stock = (int) $this->variant()->fresh()->stock_qty;

        $lost = app(EcommerceCourierService::class)->markLost($sub->id, 'Driver unreachable for two days');

        $this->assertSame('delivery_failed', $lost->status->value);
        $this->assertSame('lost', $lost->delivery_failure_code);
        $this->assertSame('platform', $lost->delivery_fault);
        $this->assertEquals((float) $sub->total, $lost->refunded_amount, 'platform fault: refunded in full, delivery included');
        $this->assertEquals(5000.0, (float) DB::table('user_wallet')->value('amount_balance'));
        $this->assertSame($stock, (int) $this->variant()->fresh()->stock_qty, 'the goods are gone: nothing is put back on the shelf');
        $this->assertSame(0, \Modules\Ecommerce\Models\EcommerceSellerLedgerEntry::query()->count(), 'no sale, no credit');
        $this->assertStringContainsString('delivery', strtolower(collect($this->pushesTo('customer-token'))->last()['title']));

        // The sweep must not send a return leg for a parcel that is gone.
        app(EcommerceCourierService::class)->sweep();
        $this->assertNull($lost->fresh()->courier_return_order_id);
        $this->assertSame(0, CourierOrder::query()->where('leg', 'return')->count());

        $this->assertSame('invalid_state', $this->code(fn () => app(EcommerceCourierService::class)->markLost($sub->id, 'again')), 'once only');
        $this->assertEquals((float) $sub->total, $sub->fresh()->refunded_amount);
    }

    public function test_only_a_parcel_with_the_courier_can_be_marked_lost(): void
    {
        $sub = $this->delivered();
        $this->assertSame('invalid_state', $this->code(fn () => app(EcommerceCourierService::class)->markLost($sub->id, 'oops')));
        $this->assertSame('not_found', $this->code(fn () => app(EcommerceCourierService::class)->markLost(99999, 'oops')));
    }

    public function test_marking_lost_before_pickup_withdraws_the_open_job(): void
    {
        $sub = $this->packed('cod');
        $jobId = $sub->fresh()->courier_order_id;

        app(EcommerceCourierService::class)->markLost($sub->id, 'Seller never had it');

        $this->assertSame('cancelled', CourierOrder::query()->find($jobId)->status);
        $this->assertSame(0.0, $sub->fresh()->refunded_amount, 'cash order: nothing was collected, nothing to give back');
    }

    public function test_the_admin_endpoints_for_the_detail_page_and_marking_lost(): void
    {
        $sub = $this->packed('wallet', 2);
        $this->admin();

        $d = $this->getJson("/ecommerce/admin/orders/{$sub->id}/detail")->assertOk()->json('data');
        $this->assertSame($sub->sub_order_no, $d['sub_order_no']);
        $this->assertSame('awaiting_courier', $d['status']);
        $this->assertSame('One', $d['seller']['name']);
        $this->assertSame('12 MG Road', $d['customer']['address']);
        $this->assertEquals($sub->total, $d['money']['total']);
        $this->assertNotEmpty($d['courier']['job']['order_no']);
        $this->assertSame($sub->fresh()->pickup_code, $d['courier']['pickup_code']);
        $this->assertTrue($d['can_cancel'] && $d['can_mark_lost']);
        $this->assertContains('packed', array_column($d['timeline'], 'type'));

        $this->postJson("/ecommerce/admin/orders/{$sub->id}/mark-lost", [])->assertStatus(422);
        $this->postJson("/ecommerce/admin/orders/{$sub->id}/mark-lost", ['reason' => 'Driver vanished'])->assertOk()->assertJsonPath('status', 'delivery_failed');
        $this->postJson("/ecommerce/admin/orders/{$sub->id}/mark-lost", ['reason' => 'Driver vanished'])->assertStatus(409);

        $after = $this->getJson("/ecommerce/admin/orders/{$sub->id}/detail")->json('data');
        $this->assertSame('lost', $after['courier']['failure_code']);
        $this->assertFalse($after['can_mark_lost']);
        $this->assertSame('mark_lost', $after['admin_actions'][0]['action']);
        $this->assertSame('Driver vanished', $after['admin_actions'][0]['note']);
        $this->getJson('/ecommerce/admin/orders/99999/detail')->assertNotFound();
    }

    public function test_the_detail_page_lists_returns_and_the_sellers_ledger(): void
    {
        $sub = $this->delivered();
        $this->returns()->request($this->user, $sub->id, $this->lines(1), 'defective', null, ['p.jpg']);
        $this->admin();

        $d = $this->getJson("/ecommerce/admin/orders/{$sub->id}/detail")->assertOk()->json('data');
        $this->assertCount(1, $d['returns']);
        $this->assertSame('sale', $d['ledger'][0]['type']);
        $this->assertFalse($d['can_mark_lost']);
    }

    public function test_pruning_removes_only_abandoned_carts(): void
    {
        $fresh = DB::table('ecommerce_carts')->insertGetId(['user_id' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
        $other = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Old', 'mobile' => '55']));
        $oldEmpty = DB::table('ecommerce_carts')->insertGetId(['user_id' => $other->id, 'created_at' => now()->subDays(40), 'updated_at' => now()->subDays(40)]);
        $third = \App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Gone', 'mobile' => '56']));
        $stale = DB::table('ecommerce_carts')->insertGetId(['user_id' => $third->id, 'created_at' => now()->subDays(120), 'updated_at' => now()->subDays(120)]);
        DB::table('ecommerce_cart_items')->insert(['ecommerce_cart_id' => $stale, 'ecommerce_product_variant_id' => $this->variant()->id, 'ecommerce_store_id' => $this->seller->id, 'quantity' => 1, 'unit_price_snapshot' => 100, 'created_at' => now()->subDays(120), 'updated_at' => now()->subDays(120)]);

        $this->artisan('ecommerce:prune', ['--dry-run' => true])->expectsOutputToContain('Would delete 2 abandoned cart')->assertSuccessful();
        $this->assertSame(3, DB::table('ecommerce_carts')->count());
        $this->artisan('ecommerce:prune')->assertSuccessful();

        $this->assertSame([$fresh], DB::table('ecommerce_carts')->pluck('id')->all());
        $this->assertSame(0, DB::table('ecommerce_cart_items')->count());
        $this->assertNotNull($oldEmpty);
    }
}
