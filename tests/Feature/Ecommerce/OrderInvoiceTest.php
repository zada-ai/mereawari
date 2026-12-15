<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Modules\Ecommerce\Services\EcommerceOrderInvoicePresenter;

/**
 * Invoices: every figure is the one the checkout stored, only delivered shares are invoiced, refunds come off the
 * total, and the seller copy shows one share with its commission.
 */
class OrderInvoiceTest extends EcommerceReturnTestCase
{
    private function invoices(): EcommerceOrderInvoicePresenter
    {
        return app(EcommerceOrderInvoicePresenter::class);
    }

    private function admin(): void
    {
        $this->withoutMiddleware();
        Schema::create('third_party_settings', function ($t) {
            $t->increments('id');
            $t->string('module')->nullable();
            $t->string('name')->nullable();
            $t->text('value')->nullable();
            $t->timestamps();
        });
        Sanctum::actingAs(\App\Models\User::query()->findOrFail(DB::table('users')->insertGetId(['name' => 'Admin'])));
    }

    public function test_the_customer_invoice_ties_to_the_order_and_its_lines(): void
    {
        $sub = $this->delivered();
        $order = $sub->order;

        $inv = $this->invoices()->build($order, 'customer');

        $this->assertEquals($order->grand_total, $inv['totals']['total']);
        $this->assertEquals($order->items_total, $inv['totals']['items']);
        $this->assertEquals($order->tax_total, $inv['totals']['tax']);
        $this->assertEquals($order->shipping_total, $inv['totals']['shipping']);
        $this->assertEquals($order->handling_total, $inv['totals']['handling']);
        $section = $inv['sections'][0];
        $this->assertEqualsWithDelta($section['items_total'], array_sum(array_column($section['items'], 'line_total')), 0.02);
        $this->assertCount(2, $section['items']);
        $this->assertSame('One', $section['seller']['name']);
        $this->assertArrayNotHasKey('commission', $section, 'a customer never sees the platform commission');
        $this->assertFalse($inv['partial']);
        $this->assertEquals($inv['totals']['total'], round($inv['totals']['items'] + $inv['totals']['tax'] + $inv['totals']['shipping'] + $inv['totals']['handling'], 2));
    }

    public function test_a_refunded_return_comes_off_the_net_total(): void
    {
        $sub = $this->delivered();
        $r = $this->received($sub, $this->linesFor($sub, 1), 'defective');
        $this->returns()->sellerAccept($r->id, $this->seller->id, false);

        $inv = $this->invoices()->build($sub->order->fresh(), 'customer');

        $this->assertGreaterThan(0, $inv['totals']['refunded']);
        $this->assertEquals($sub->fresh()->refunded_amount, $inv['totals']['refunded']);
        $this->assertEquals(round($sub->order->grand_total - $sub->fresh()->refunded_amount, 2), $inv['totals']['net']);
    }

    public function test_only_delivered_shares_are_invoiced_and_the_invoice_says_it_is_partial(): void
    {
        $sub = $this->delivered();
        $extra = $sub->replicate();
        $extra->sub_order_no = $sub->sub_order_no.'-X';
        $extra->status = 'cancelled';
        $extra->save();
        DB::table('ecommerce_sub_orders')->where('id', $extra->id)->update(['ecommerce_order_id' => $sub->ecommerce_order_id]);

        $inv = $this->invoices()->build($sub->order->fresh(), 'customer');

        $this->assertCount(1, $inv['sections']);
        $this->assertSame($sub->sub_order_no, $inv['sections'][0]['sub_order_no']);
        $this->assertTrue($inv['partial']);
    }

    public function test_an_order_with_nothing_delivered_has_no_invoice(): void
    {
        $order = $this->place('cod', 1);

        $this->assertNull($this->invoices()->build($order, 'customer'));
        $this->assertNull($this->invoices()->build($order, 'seller', $order->subOrders[0]->id));
    }

    public function test_the_seller_copy_is_one_share_with_commission_and_net(): void
    {
        $sub = $this->delivered();

        $inv = $this->invoices()->build($sub->order, 'seller', $sub->id);
        $this->assertEquals($sub->commission_amount, $inv['sections'][0]['commission']);
        $this->assertEquals($sub->seller_net, $inv['sections'][0]['seller_net']);

        $this->assertNull($this->invoices()->build($sub->order, 'seller', $sub->id + 999), 'a share that is not on the order has no copy');
    }

    public function test_the_endpoint_renders_the_invoice_and_refuses_what_is_not_ready(): void
    {
        $sub = $this->delivered();
        $this->admin();

        $html = $this->get("/ecommerce/admin/orders/{$sub->id}/invoice")->assertOk()->getContent();
        $this->assertStringContainsString($sub->order->order_no, $html);
        $this->assertStringContainsString('Sold by One', $html);
        $this->assertStringNotContainsString('Platform commission', $html);

        $this->assertStringContainsString('Platform commission', $this->get("/ecommerce/admin/orders/{$sub->id}/invoice?type=seller")->assertOk()->getContent());
        $this->get("/ecommerce/admin/orders/{$sub->id}/invoice?type=junk")->assertStatus(400);
        $this->get('/ecommerce/admin/orders/99999/invoice')->assertNotFound();

        $open = $this->place('cod', 1)->subOrders[0];
        $this->get("/ecommerce/admin/orders/{$open->id}/invoice")->assertStatus(422);
    }
}
