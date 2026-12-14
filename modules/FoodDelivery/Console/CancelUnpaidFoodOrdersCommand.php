<?php

namespace Modules\FoodDelivery\Console;

use Illuminate\Console\Command;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Services\FoodCustomerOrderService;

/**
 * @group Food-Command-Cancel-Unpaid-Orders
 *
 * Cron: auto-cancel online orders still in pending_payment past food_order_auto_cancel_mins.
 */
class CancelUnpaidFoodOrdersCommand extends Command
{
    protected $signature = 'food-delivery:cancel-unpaid-orders';

    protected $description = 'Auto-cancel online food orders that remain unpaid past the configured timeout';

    /** Cancel unpaid pending_payment orders older than the configured timeout. */
    public function handle(FoodCustomerOrderService $orders): int
    {
        $minutes = max((int) (get_settings('food_order_auto_cancel_mins') ?: 15), 1);
        $cutoff = now()->subMinutes($minutes);

        $cancelled = 0;

        FoodOrder::query()
            ->where('status', FoodOrderStatus::PendingPayment)
            ->where('is_paid', false)
            ->where('created_at', '<=', $cutoff)
            ->orderBy('id')
            ->chunkById(50, function ($chunk) use ($orders, &$cancelled) {
                foreach ($chunk as $order) {
                    try {
                        $orders->cancelUnpaidBySystem($order);
                        $cancelled++;
                    } catch (\Throwable $e) {
                        $this->warn("Failed to cancel order {$order->id}: {$e->getMessage()}");
                    }
                }
            });

        $this->info("Cancelled {$cancelled} unpaid food order(s).");

        return self::SUCCESS;
    }
}
