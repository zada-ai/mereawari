<?php

namespace Modules\FoodDelivery\Services;

use App\Models\Admin\Driver;
use App\Models\Request\Request;
use Modules\FoodDelivery\Models\FoodOrder;

/**
 * Builds request_bills for food trips from settled food-order amounts
 * (not taxi zone distance/time pricing).
 */
class FoodRequestBillBuilder
{
    /**
     * @return array<string, float|int|string|null>
     */
    public function build(Request $requestDetail, ?Driver $driver, float $distance = 0, float $duration = 0): array
    {
        $order = $requestDetail->food_order_id
            ? FoodOrder::query()->find($requestDetail->food_order_id)
            : null;

        $grossDriver = round((float) ($order?->delivery_fee_driver_amount ?? 0), 2);
        $platformDelivery = round((float) ($order?->delivery_fee_platform_amount ?? 0), 2);
        $deliveryFee = round((float) ($order?->delivery_fee ?? ($grossDriver + $platformDelivery)), 2);

        // If settlement amounts were not persisted yet, derive the same split used by StoreEarningsService.
        if ($order && $deliveryFee > 0 && $grossDriver <= 0 && $platformDelivery <= 0) {
            $split = app(StoreEarningsService::class)->computeDeliveryFeeSplit($deliveryFee);
            $grossDriver = $split['driver'];
            $platformDelivery = $split['platform'];
        }

        // Last-resort fallback for legacy rows that only stored ETA as the driver share.
        if ($grossDriver <= 0 && $platformDelivery <= 0) {
            $grossDriver = round((float) ($requestDetail->request_eta_amount ?? 0), 2);
        }

        $customerTotal = round((float) ($order?->total_price ?? $deliveryFee), 2);
        $serviceTax = round((float) ($order?->service_tax ?? 0), 2);

        $adminFromDriver = $this->adminCommissionFromDriver($grossDriver, $driver);
        $netDriver = max(0, round($grossDriver - $adminFromDriver, 2));

        return [
            'base_price' => $deliveryFee,
            'base_distance' => 0,
            'price_per_distance' => 0,
            'distance_price' => 0,
            'price_per_time' => 0,
            'time_price' => 0,
            'waiting_charge' => 0,
            'cancellation_fee' => 0,
            'service_tax' => $serviceTax,
            'service_tax_percentage' => 0,
            'promo_discount' => round((float) (($order?->promo_discount_amount ?? 0) + ($order?->offer_discount_amount ?? 0)), 2),
            'admin_commision' => $platformDelivery,
            'admin_commision_with_tax' => round($platformDelivery + $adminFromDriver, 2),
            'admin_commission_from_driver' => $adminFromDriver,
            'driver_commision' => $netDriver,
            'driver_total_tips' => 0,
            'total_amount' => $customerTotal,
            'total_distance' => $distance,
            'total_time' => $duration,
            'agent_commision' => 0,
            'franchise_owner_commision' => 0,
            'airport_surge_fee' => 0,
        ];
    }

    /**
     * Admin cut from the driver's delivery share (settings + subscription waiver).
     */
    public function adminCommissionFromDriver(float $grossDriverShare, ?Driver $driver): float
    {
        if ($grossDriverShare <= 0) {
            return 0.0;
        }

        $rate = (float) (get_settings('food_admin_commission_from_driver') ?: 0);
        $type = (int) (get_settings('food_admin_commission_type_from_driver') ?? 1); // 1=% 0=fixed

        $admin = $type === 1
            ? round($grossDriverShare * ($rate / 100), 2)
            : round($rate, 2);

        if (
            $driver
            && (bool) $driver->is_subscribed
            && get_settings('driver_register_module') !== 'commission'
        ) {
            $admin = 0.0;
        }

        return max(0.0, min($admin, $grossDriverShare));
    }

    /**
     * Net driver share after food admin commission (for wallet credits).
     */
    public function netDriverShare(FoodOrder $order, ?Driver $driver): float
    {
        $gross = round((float) ($order->delivery_fee_driver_amount ?? 0), 2);

        return max(0.0, round($gross - $this->adminCommissionFromDriver($gross, $driver), 2));
    }
}
