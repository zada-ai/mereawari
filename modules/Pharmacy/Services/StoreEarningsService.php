<?php

namespace Modules\Pharmacy\Services;

use Modules\Pharmacy\Enums\PharmacyOrderChannel;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Enums\PharmacyPaymentMethod;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyPromoCodeUsage;
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * @group Pharmacy-Service-Store-Earnings
 *
 * Computes store commission, delivery-fee split, and finalizes order settlements.
 * Store Offers are a promo-code wrapper (see PharmacyStoreOffer), not an independent
 * discount type, so netting the promo discount also covers offer-driven discounts.
 */
class StoreEarningsService
{
    /**
     * @return array<int, PharmacyOrderStatus>
     */
    public function completedStatuses(): array
    {
        return [PharmacyOrderStatus::Delivered, PharmacyOrderStatus::Rated];
    }

    public function isPayoutEligible(PharmacyOrder $order): bool
    {
        if ($order->channel === PharmacyOrderChannel::Pos) {
            return false;
        }

        return in_array($order->status, $this->completedStatuses(), true);
    }

    public function computeCommission(PharmacyStore $store, float $subtotal): float
    {
        if ($subtotal <= 0) {
            return 0.0;
        }

        $type = $store->commission_type;
        $value = $store->admin_commission;

        if ($value === null || $value === '') {
            $type = (int) (get_settings('admin_commission_type_for_pharmacy_store') ?: 1);
            $value = (float) (get_settings('admin_commission_for_pharmacy_store') ?: 0);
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

        $platformShare = (float) (get_settings('pharmacy_delivery_fee_platform_share') ?: 20);
        $driverShare = (float) (get_settings('pharmacy_delivery_fee_driver_share') ?: 80);
        $totalShare = $platformShare + $driverShare;

        if ($totalShare <= 0) {
            return ['platform' => 0.0, 'driver' => round($deliveryFee, 2)];
        }

        $platformAmount = round($deliveryFee * ($platformShare / $totalShare), 2);
        $driverAmount = round($deliveryFee - $platformAmount, 2);

        return ['platform' => $platformAmount, 'driver' => $driverAmount];
    }

    public function computeStoreNetAmount(PharmacyOrder $order): float
    {
        $subtotal = round((float) ($order->store_price ?: $order->base_price), 2);
        $store = $order->store ?? PharmacyStore::query()->find($order->pharmacy_store_id);

        if (! $store) {
            return max(0, $subtotal);
        }

        $commission = $this->computeCommission($store, $subtotal);
        $promoDiscount = $this->resolvePromoDiscount($order);

        return max(0, round($subtotal - $commission - $promoDiscount, 2));
    }

    /** Resolve the promo/offer discount amount actually applied on the order. */
    public function resolvePromoDiscount(PharmacyOrder $order): float
    {
        if (! $order->promo_id) {
            return 0.0;
        }

        $usage = PharmacyPromoCodeUsage::query()
            ->where('pharmacy_order_id', $order->id)
            ->value('discount_applied');

        if ($usage !== null) {
            return round((float) $usage, 2);
        }

        return round((float) ($order->discount ?? 0), 2);
    }

    /** Persist settlement amounts and post COD ledger or driver earnings. */
    public function finalizeSettlement(PharmacyOrder $order, ?int $driverId = null): PharmacyOrder
    {
        if (! $this->isPayoutEligible($order)) {
            return $order;
        }

        $store = $order->store ?? PharmacyStore::query()->findOrFail($order->pharmacy_store_id);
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

        if ($order->payment_method === PharmacyPaymentMethod::Cash) {
            $updates['is_paid'] = true;
        }

        $order->update($updates);
        $order = $order->fresh(['trip']);

        if ($order->payment_method === PharmacyPaymentMethod::Cash) {
            app(PharmacyCodLedgerService::class)->postCodDelivery($order, $driverId);
        }

        $order->update(['settlement_finalized_at' => now()]);

        return $order->fresh();
    }

    /** Finalize settlement for completed store orders that were never settled. */
    public function backfillStore(PharmacyStore $store): int
    {
        $count = 0;

        PharmacyOrder::query()
            ->where('pharmacy_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, $this->completedStatuses()))
            ->where('channel', '!=', PharmacyOrderChannel::Pos)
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
