<?php

namespace Modules\FoodDelivery\Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Modules\FoodDelivery\Enums\FoodOrderChannel;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Enums\FoodOrderType;
use Modules\FoodDelivery\Enums\FoodPaymentMethod;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodOrderItem;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuItem;
use Modules\FoodDelivery\Services\FoodOrderService;

class FoodDeliveryOrderDemoSeeder extends Seeder
{
    public function run(int $ordersPerStore = 5, int $maxStores = 10): void
    {
        $customer = User::query()
            ->whereHas('roles', fn ($q) => $q->where('slug', 'user'))
            ->first();

        if (! $customer) {
            $this->command?->warn('No customer user found — skipping demo orders.');

            return;
        }

        $stores = FoodStore::query()
            ->where('branch_code', 'like', 'FDEMO-%')
            ->where('approve', true)
            ->where('active', true)
            ->orderBy('id')
            ->limit($maxStores)
            ->get();

        if ($stores->isEmpty()) {
            $this->command?->warn('No demo stores found — run food-delivery:seed-catalog first.');

            return;
        }

        $statuses = [
            FoodOrderStatus::Placed,
            FoodOrderStatus::StoreAccepted,
            FoodOrderStatus::Preparing,
            FoodOrderStatus::ReadyForPickup,
            FoodOrderStatus::Delivered,
        ];

        $posTypes = [
            FoodOrderType::DineIn,
            FoodOrderType::Takeaway,
            FoodOrderType::Pickup,
        ];

        foreach ($stores as $store) {
            $menuItems = MenuItem::query()
                ->where('food_store_id', $store->id)
                ->where('active', true)
                ->limit(3)
                ->get();

            if ($menuItems->isEmpty()) {
                continue;
            }

            for ($i = 0; $i < $ordersPerStore; $i++) {
                $status = $statuses[$i % count($statuses)];
                $this->createDemoOrder($store, $customer, $menuItems, $status, FoodOrderChannel::Online, FoodOrderType::Delivery, $i, $ordersPerStore);
            }

            for ($i = 0; $i < 3; $i++) {
                $posType = $posTypes[$i % count($posTypes)];
                $posStatus = $statuses[($i + 1) % count($statuses)];
                $this->createDemoOrder($store, $customer, $menuItems, $posStatus, FoodOrderChannel::Pos, $posType, $i, 3, true);
            }
        }

        $this->command?->info('Demo food orders seeded for '.$stores->count().' stores.');
    }

    /**
     * @param  \Illuminate\Support\Collection<int, MenuItem>  $menuItems
     */
    private function createDemoOrder(
        FoodStore $store,
        User $customer,
        $menuItems,
        FoodOrderStatus $status,
        FoodOrderChannel $channel,
        FoodOrderType $orderType,
        int $index,
        int $batchSize,
        bool $isPos = false
    ): void {
        $itemTotal = 0.0;
        $deliveryFee = $orderType === FoodOrderType::Delivery ? 29.0 : 0.0;

        $order = FoodOrder::create([
            'user_id' => $customer->id,
            'food_store_id' => $store->id,
            'order_no' => FoodOrderService::generateOrderNo(),
            'status' => $status,
            'order_channel' => $channel,
            'order_type' => $orderType,
            'table_number' => $orderType === FoodOrderType::DineIn ? 'T'.($index + 1) : null,
            'customer_name' => $isPos ? 'Walk-in Customer' : $customer->name,
            'customer_mobile' => $isPos ? null : $customer->mobile,
            'delivery_lat' => $orderType === FoodOrderType::Delivery ? $store->latitude : null,
            'delivery_lng' => $orderType === FoodOrderType::Delivery ? $store->longitude : null,
            'delivery_address' => $orderType === FoodOrderType::Delivery
                ? 'Demo customer address near '.$store->name
                : null,
            'base_price' => 0,
            'total_price' => 0,
            'delivery_fee' => $deliveryFee,
            'service_tax' => 0,
            'store_price' => 0,
            'payment_opt' => FoodPaymentMethod::Cash->paymentOpt(),
            'payment_method' => $isPos ? FoodPaymentMethod::Cash : null,
            'is_paid' => true,
            'otp' => $isPos ? null : (string) random_int(1000, 9999),
            'notes' => $isPos ? 'Demo POS order' : 'Demo online order for restaurant portal testing',
        ]);

        foreach ($menuItems as $menuItem) {
            $linePrice = (float) $menuItem->base_price;
            $itemTotal += $linePrice;

            FoodOrderItem::create([
                'food_order_id' => $order->id,
                'food_menu_item_id' => $menuItem->id,
                'quantity' => 1,
                'base_price' => $linePrice,
                'price' => $linePrice,
            ]);
        }

        $order->update([
            'base_price' => $itemTotal,
            'store_price' => $itemTotal,
            'total_price' => $itemTotal + $deliveryFee,
            'created_at' => now()->subMinutes(($batchSize - $index) * 12),
            'updated_at' => now()->subMinutes(($batchSize - $index) * 12),
        ]);
    }
}
