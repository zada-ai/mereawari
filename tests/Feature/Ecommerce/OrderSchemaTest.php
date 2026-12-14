<?php

namespace Tests\Feature\Ecommerce;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceOrderEvent;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/** The order tables are built now and used by checkout next: prove they hold a real order graph. */
class OrderSchemaTest extends EcommerceTestCase
{
    private function order(int $userId, ?string $token = null): EcommerceOrder
    {
        return EcommerceOrder::query()->create([
            'order_no' => 'EC'.random_int(100000, 999999),
            'user_id' => $userId,
            'client_token' => $token,
            'delivery_address' => '5 Test Road',
            'payment_method' => 'cod',
            'items_total' => 200,
            'grand_total' => 230,
        ]);
    }

    public function test_an_order_graph_round_trips_with_uuid_ids_and_casts(): void
    {
        $seller = $this->makeSeller('S');
        $order = $this->order(1);
        $this->assertTrue(\Illuminate\Support\Str::isUuid($order->id));

        $sub = EcommerceSubOrder::query()->create([
            'ecommerce_order_id' => $order->id,
            'ecommerce_store_id' => $seller->id,
            'sub_order_no' => $order->order_no.'-1',
            'status' => EcommerceSubOrderStatus::Placed,
            'items_total' => 200,
            'total' => 230,
            'seller_confirm_by' => now()->addHours(12),
        ]);
        $sub->items()->create([
            'product_name' => 'Tee', 'variant_label' => 'S / Red', 'sku' => 'TEE-S', 'unit_price' => 100,
            'quantity' => 2, 'line_total' => 200, 'commission_percent' => 10, 'is_returnable' => true, 'return_window_days' => 7,
        ]);
        EcommerceOrderEvent::query()->create(['ecommerce_order_id' => $order->id, 'ecommerce_sub_order_id' => $sub->id, 'type' => 'placed', 'actor' => 'customer', 'meta' => ['n' => 1]]);

        $fresh = EcommerceOrder::query()->with(['subOrders.items', 'events'])->findOrFail($order->id);
        $this->assertSame(EcommerceSubOrderStatus::Placed, $fresh->subOrders[0]->status);
        $this->assertSame(200.0, $fresh->subOrders[0]->items->sum('line_total'));
        $this->assertSame(['n' => 1], $fresh->events[0]->meta);
        $this->assertNotNull($fresh->events[0]->created_at);
        $this->assertTrue($fresh->subOrders[0]->seller_confirm_by->isFuture());
    }

    public function test_a_client_token_places_an_order_at_most_once_per_customer(): void
    {
        $this->order(1, 'tok-1');
        $this->order(2, 'tok-1'); // another customer may reuse a token

        $this->expectException(QueryException::class);
        $this->order(1, 'tok-1');
    }

    public function test_many_orders_without_a_token_are_fine(): void
    {
        $this->order(1);
        $this->order(1);
        $this->assertSame(2, EcommerceOrder::query()->where('user_id', 1)->count());
    }

    public function test_deleting_an_order_removes_its_sub_orders_items_and_events(): void
    {
        $seller = $this->makeSeller('S');
        $order = $this->order(1);
        $sub = EcommerceSubOrder::query()->create(['ecommerce_order_id' => $order->id, 'ecommerce_store_id' => $seller->id, 'sub_order_no' => 'X-1', 'status' => 'placed']);
        $sub->items()->create(['product_name' => 'Tee', 'sku' => 'T', 'unit_price' => 1, 'quantity' => 1, 'line_total' => 1]);
        EcommerceOrderEvent::query()->create(['ecommerce_order_id' => $order->id, 'type' => 'placed']);

        $order->delete();

        $this->assertSame(0, DB::table('ecommerce_sub_orders')->count());
        $this->assertSame(0, DB::table('ecommerce_sub_order_items')->count());
        $this->assertSame(0, DB::table('ecommerce_order_events')->count());
    }

    public function test_status_helpers(): void
    {
        $this->assertTrue(EcommerceSubOrderStatus::Cancelled->isFailed());
        $this->assertTrue(EcommerceSubOrderStatus::Expired->isFailed());
        $this->assertFalse(EcommerceSubOrderStatus::Packed->isFailed());
        $this->assertTrue(EcommerceSubOrderStatus::Placed->customerCanCancel());
        $this->assertTrue(EcommerceSubOrderStatus::SellerConfirmed->customerCanCancel());
        $this->assertFalse(EcommerceSubOrderStatus::Packed->customerCanCancel());
    }
}
