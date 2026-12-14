<?php

namespace Modules\Grocery\Services;

use Modules\Grocery\Enums\GroceryOrderChannel;
use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Grocery\Enums\GroceryPaymentMethod;
use Modules\Grocery\Models\GroceryOrder;
use Modules\Grocery\Models\GroceryPromoCodeUsage;
use Modules\Grocery\Models\GroceryStore;

/**
 * @group Grocery-Service-Store-Earnings
 *
 * Computes store commission, delivery-fee split, and finalizes order settlements.
 * Store Offers are a promo-code wrapper (see GroceryStoreOffer), not an independent
 * discount type, so netting the promo discount also covers offer-driven discounts.
 */
class StoreEarningsService
{
    /**
     * @return array<int, GroceryOrderStatus>
     */
    public function completedStatuses(): array
    {
        return [GroceryOrderStatus::Delivered, GroceryOrderStatus::Rated];
    }

    public function isPayoutEligible(GroceryOrder $order): bool
    {
        if ($order->channel === GroceryOrderChannel::Pos) {
            return false;
        }

        return in_array($order->status, $this->completedStatuses(), true);
    }

    public function computeCommission(GroceryStore $store, float $subtotal): float
    {
        if ($subtotal <= 0) {
            return 0.0;
        }

        $type = $store->commission_type;
        $value = $store->admin_commission;

        if ($value === null || $value === '') {
            $type = (int) (get_settings('admin_commission_type_for_grocery_store') ?: 1);
            $value = (float) (get_settings('admin_commission_for_grocery_store') ?: 0);
        } else {
            $value = (float) $value;
            $type = $this->normalizeCommissionType($store->commission_type);
        }

        if ($type === 0 || $type === 'fixed' || $type === 'flat') {
            return round(min($value, $subtotal), 2);
        }

        return round($subtotal * ($value / 100), 2);
    }

    /**
     * @return array{platform: float, driver: float}
     */
    public function computeDeliveryFeeSplit(float $deliveryFee): array
    {
        if ($deliveryFee <= 0) {
            return ['platform' => 0.0, 'driver' => 0.0];
        }

        $platformShare = (float) (get_settings('grocery_delivery_fee_platform_share') ?: 20);
        $driverShare = (float) (get_settings('grocery_delivery_fee_driver_share') ?: 80);
        $totalShare = $platformShare + $driverShare;

        if ($totalShare <= 0) {
            return ['platform' => 0.0, 'driver' => round($deliveryFee, 2)];
        }

        $platformAmount = round($deliveryFee * ($platformShare / $totalShare), 2);
        $driverAmount = round($deliveryFee - $platformAmount, 2);

        return ['platform' => $platformAmount, 'driver' => $driverAmount];
    }

    public function computeStoreNetAmount(GroceryOrder $order): float
    {
        $subtotal = round((float) ($order->store_price ?: $order->base_price), 2);
        $store = $order->store ?? GroceryStore::query()->find($order->grocery_store_id);

        if (! $store) {
            return max(0, $subtotal);
        }

        $commission = $this->computeCommission($store, $subtotal);
        $promoDiscount = $this->resolvePromoDiscount($order);

        return max(0, round($subtotal - $commission - $promoDiscount, 2));
    }

    /** Resolve the promo/offer discount amount actually applied on the order. */
    public function resolvePromoDiscount(GroceryOrder $order): float
    {
        if (! $order->promo_id) {
            return 0.0;
        }

        $usage = GroceryPromoCodeUsage::query()
            ->where('grocery_order_id', $order->id)
            ->value('discount_applied');

        if ($usage !== null) {
            return round((float) $usage, 2);
        }

        return round((float) ($order->discount ?? 0), 2);
    }

    /** Persist settlement amounts and post COD ledger or driver earnings. */
    public function finalizeSettlement(GroceryOrder $order, ?int $driverId = null): GroceryOrder
    {
        if (! $this->isPayoutEligible($order)) {
            return $order;
        }

        $store = $order->store ?? GroceryStore::query()->findOrFail($order->grocery_store_id);
        $subtotal = round((float) ($order->store_price ?: $order->base_price), 2);
        $commission = $this->computeCommission($store, $subtotal);
        $promoDiscount = $this->resolvePromoDiscount($order);
        $netAmount = max(0, round($subtotal - $commission - $promoDiscount, 2));
        $feeSplit = $this->computeDeliveryFeeSplit((float) $order->delivery_fee);

        $updates = [
            'admin_commission_amount' => $commission,
            'promo_discount_amount' => $promoDiscount,
            'store_net_amount' => $netAmount,
            'delivery_fee_platform_amount' => $feeSplit['platform'],
            'delivery_fee_driver_amount' => $feeSplit['driver'],
        ];

        if ($order->payment_method === GroceryPaymentMethod::Cash) {
            $updates['is_paid'] = true;
        }

        $order->update($updates);
        $order = $order->fresh(['trip']);

        if ($order->payment_method === GroceryPaymentMethod::Cash) {
            app(GroceryCodLedgerService::class)->postCodDelivery($order, $driverId);
        }

        $order->update(['settlement_finalized_at' => now()]);

        return $order->fresh();
    }

    /** Finalize settlement for completed store orders that were never settled. */
    public function backfillStore(GroceryStore $store): int
    {
        $count = 0;

        GroceryOrder::query()
            ->where('grocery_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, $this->completedStatuses()))
            ->where('channel', '!=', GroceryOrderChannel::Pos)
            ->whereNull('settlement_finalized_at')
            ->orderBy('created_at')
            ->chunk(100, function ($orders) use (&$count) {
                foreach ($orders as $order) {
                    $this->finalizeSettlement($order);
                    $count++;
                }
            });

        return $count;
    }

    private function normalizeCommissionType(mixed $type): int
    {
        if ($type === 'percentage' || $type === 1 || $type === '1') {
            return 1;
        }

        return 0;
    }
}
