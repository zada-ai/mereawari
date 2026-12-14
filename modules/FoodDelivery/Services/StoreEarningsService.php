<?php

namespace Modules\FoodDelivery\Services;

use App\Base\Constants\Taxi\PaymentType;
use Modules\FoodDelivery\Enums\FoodOrderChannel;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodPromoCodeUsage;
use Modules\FoodDelivery\Models\FoodStore;

/**
 * @group Food-Service-Store-Earnings
 *
 * Computes store commission, discounts, delivery-fee split, and finalizes order settlements.
 */
class StoreEarningsService
{
    /**
     * Order statuses treated as completed for payout/settlement eligibility.
     *
     * @return array<int, FoodOrderStatus>
     */
    public function completedStatuses(): array
    {
        return [FoodOrderStatus::Delivered, FoodOrderStatus::Rated];
    }

    /**
     * Whether the order can be settled into store payout earnings (excludes POS).
     */
    public function isPayoutEligible(FoodOrder $order): bool
    {
        if ($order->order_channel === FoodOrderChannel::Pos) {
            return false;
        }

        return in_array($order->status, $this->completedStatuses(), true);
    }

    /**
     * Compute admin commission for a store subtotal (fixed or percentage).
     */
    public function computeCommission(FoodStore $store, float $subtotal): float
    {
        if ($subtotal <= 0) {
            return 0.0;
        }

        $type = $store->commission_type;
        $value = $store->admin_commission;

        if ($value === null || $value === '') {
            $type = (int) (get_settings('admin_commission_type_for_store') ?: 1);
            $value = (float) (get_settings('admin_commission_for_store') ?: 0);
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
     * Resolve promo discount applied to the order (usage row preferred).
     */
    public function resolvePromoDiscount(FoodOrder $order): float
    {
        if (! $order->promo_id) {
            return 0.0;
        }

        $usage = FoodPromoCodeUsage::query()
            ->where('food_order_id', $order->id)
            ->value('discount_applied');

        if ($usage !== null) {
            return round((float) $usage, 2);
        }

        return round((float) ($order->discount ?? 0), 2);
    }

    /**
     * Resolve store offer discount amount on the order.
     */
    public function resolveOfferDiscount(FoodOrder $order): float
    {
        return round((float) ($order->offer_discount_amount ?? 0), 2);
    }

    /**
     * Split delivery fee between platform and driver using configured shares.
     *
     * @return array{platform: float, driver: float}
     */
    public function computeDeliveryFeeSplit(float $deliveryFee): array
    {
        if ($deliveryFee <= 0) {
            return ['platform' => 0.0, 'driver' => 0.0];
        }

        $platformShare = (float) (get_settings('food_delivery_fee_platform_share') ?: 20);
        $driverShare = (float) (get_settings('food_delivery_fee_driver_share') ?: 80);
        $totalShare = $platformShare + $driverShare;

        if ($totalShare <= 0) {
            return ['platform' => 0.0, 'driver' => round($deliveryFee, 2)];
        }

        $platformAmount = round($deliveryFee * ($platformShare / $totalShare), 2);
        $driverAmount = round($deliveryFee - $platformAmount, 2);

        return [
            'platform' => $platformAmount,
            'driver' => $driverAmount,
        ];
    }

    /**
     * Compute store net after commission and discounts.
     */
    public function computeStoreNetAmount(FoodOrder $order): float
    {
        $subtotal = round((float) ($order->store_price ?: $order->base_price), 2);
        $store = $order->store ?? FoodStore::query()->find($order->food_store_id);

        if (! $store) {
            return max(0, $subtotal);
        }

        $commission = $this->computeCommission($store, $subtotal);
        $promoDiscount = $this->resolvePromoDiscount($order);
        $offerDiscount = $this->resolveOfferDiscount($order);

        return max(0, round($subtotal - $commission - $promoDiscount - $offerDiscount, 2));
    }

    /**
     * Persist settlement amounts and post COD ledger or prepaid driver earnings.
     */
    public function finalizeSettlement(FoodOrder $order, ?int $driverId = null): FoodOrder
    {
        if (! $this->isPayoutEligible($order)) {
            return $order;
        }

        $store = $order->store ?? FoodStore::query()->findOrFail($order->food_store_id);
        $subtotal = round((float) ($order->store_price ?: $order->base_price), 2);
        $commission = $this->computeCommission($store, $subtotal);
        $promoDiscount = $this->resolvePromoDiscount($order);
        $offerDiscount = $this->resolveOfferDiscount($order);
        $netAmount = max(0, round($subtotal - $commission - $promoDiscount - $offerDiscount, 2));
        $feeSplit = $this->computeDeliveryFeeSplit((float) $order->delivery_fee);

        $updates = [
            'admin_commission_amount' => $commission,
            'promo_discount_amount' => $promoDiscount,
            'offer_discount_amount' => $offerDiscount,
            'store_net_amount' => $netAmount,
            'delivery_fee_platform_amount' => $feeSplit['platform'],
            'delivery_fee_driver_amount' => $feeSplit['driver'],
        ];

        if ((int) $order->payment_opt === PaymentType::CASH) {
            $updates['is_paid'] = true;
        }

        $order->update($updates);
        $order = $order->fresh(['trip']);

        try {
            if ((int) $order->payment_opt === PaymentType::CASH) {
                app(DriverCodLedgerService::class)->postCodDelivery($order, $driverId);
            } else {
                app(FoodDriverEarningsService::class)->creditDeliveryShareOnComplete($order, $driverId);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Food settlement post-hook failed', [
                'order_id' => $order->id,
                'driver_id' => $driverId,
                'error' => $e->getMessage(),
            ]);
            throw $e;
        }

        $order->update(['settlement_finalized_at' => now()]);

        return $order->fresh();
    }

    /**
     * Finalize settlement for completed store orders that were never settled.
     */
    public function backfillStore(FoodStore $store): int
    {
        $count = 0;

        FoodOrder::query()
            ->where('food_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, $this->completedStatuses()))
            ->where('order_channel', '!=', FoodOrderChannel::Pos)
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
