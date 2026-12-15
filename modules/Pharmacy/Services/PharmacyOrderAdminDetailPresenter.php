<?php

namespace Modules\Pharmacy\Services;

use App\Models\Admin\Driver;
use App\Models\Request\Request as RideRequest;
use Carbon\Carbon;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * Builds admin pharmacy-order detail extras: timezone-formatted timeline,
 * driver/store/admin earnings split, and applied pharmacy settings. Mirrors
 * FoodDelivery's FoodOrderAdminDetailPresenter; Pharmacy has no promo/offer
 * discount split (no promo codes in v1), so the store side collapses to a
 * single "discount" bucket instead of promo + offer.
 */
class PharmacyOrderAdminDetailPresenter
{
    public function __construct(
        private readonly StoreEarningsService $earnings,
    ) {
    }

    /**
     * Admin-user timezone with fallbacks.
     */
    public function timezone(?RideRequest $trip = null): string
    {
        return auth()->user()->timezone
            ?? $trip?->timezone
            ?? config('app.timezone');
    }

    /**
     * Format a timestamp for admin UI: jS M Y, h:i:s A in admin timezone.
     */
    public function fmt(mixed $value, ?string $timezone = null): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value)
                ->setTimezone($timezone ?: $this->timezone())
                ->format('jS M Y, h:i:s A');
        } catch (\Throwable) {
            return is_string($value) ? $value : null;
        }
    }

    /**
     * Timeline rows with formatted occurred_at for the detail page.
     *
     * @return list<array{label: string, occurred_at: string|null, raw: mixed}>
     */
    public function timeline(PharmacyOrder $order, ?RideRequest $trip = null): array
    {
        $tz = $this->timezone($trip);

        $rows = [
            ['label' => 'Order created', 'raw' => $order->created_at],
            ['label' => 'Driver accepted', 'raw' => $trip?->accepted_at],
            ['label' => 'Arrived at store', 'raw' => $trip?->arrived_at],
            ['label' => 'Trip started (to customer)', 'raw' => $trip?->is_trip_start ? $trip?->trip_start_time : null],
            ['label' => 'Delivered / completed', 'raw' => $trip?->completed_at ?? $order->settlement_finalized_at],
            ['label' => 'Cancelled', 'raw' => $order->cancelled_at ?? $trip?->cancelled_at],
        ];

        return collect($rows)
            ->filter(fn (array $row) => filled($row['raw']))
            ->map(fn (array $row) => [
                'label' => $row['label'],
                'occurred_at' => $this->fmt($row['raw'], $tz),
                'raw' => $row['raw'] instanceof Carbon
                    ? $row['raw']->toIso8601String()
                    : (string) $row['raw'],
            ])
            ->values()
            ->all();
    }

    /**
     * Driver / store / admin earnings breakdown for pharmacy delivery.
     *
     * @return array<string, mixed>
     */
    public function earningsSplit(PharmacyOrder $order, ?RideRequest $trip = null, ?Driver $driver = null): array
    {
        $bill = $trip?->requestBill;
        $driver ??= $trip?->driverDetail;
        $store = $order->store;

        $symbol = $trip?->requested_currency_symbol
            ?? get_settings('currency_symbol')
            ?? '₹';

        $deliveryFee = round((float) ($order->delivery_fee ?? 0), 2);
        $grossDriver = round((float) ($order->delivery_fee_driver_amount ?? 0), 2);
        $platformDelivery = round((float) ($order->delivery_fee_platform_amount ?? 0), 2);

        if ($deliveryFee > 0 && $grossDriver <= 0 && $platformDelivery <= 0) {
            $split = $this->earnings->computeDeliveryFeeSplit($deliveryFee);
            $grossDriver = $split['driver'];
            $platformDelivery = $split['platform'];
        }

        $adminFromDriver = $this->adminCommissionFromDriver($grossDriver, $driver);
        $netDriver = max(0, round($grossDriver - $adminFromDriver, 2));
        $tips = (float) ($bill?->tips ?? $bill?->driver_total_tips ?? 0);

        $driverCommissionRate = (float) (get_settings('pharmacy_admin_commission_from_driver') ?: 0);
        $driverCommissionType = (int) (get_settings('pharmacy_admin_commission_type_from_driver') ?? 1);
        $driverSharePct = (float) (get_settings('pharmacy_delivery_fee_driver_share') ?: 80);
        $platformSharePct = (float) (get_settings('pharmacy_delivery_fee_platform_share') ?: 20);

        $subscribedWaived = $driver
            && (bool) $driver->is_subscribed
            && get_settings('driver_register_module') !== 'commission';

        $driverCommissionFormula = $subscribedWaived
            ? '0 (waived — driver is subscribed)'
            : ($driverCommissionType === 1
                ? "{$driverCommissionRate}% × {$symbol}".number_format($grossDriver, 2)
                : "Fixed {$symbol}".number_format($driverCommissionRate, 2));

        // --- Store ---
        $itemSubtotal = round((float) ($order->store_price ?: $order->base_price ?: 0), 2);
        $storeCommission = round((float) ($order->admin_commission_amount ?? 0), 2);
        $discount = round((float) ($order->discount ?? $order->promo_discount_amount ?? 0), 2);

        $storeNet = $order->store_net_amount !== null
            ? round((float) $order->store_net_amount, 2)
            : max(0, round($itemSubtotal - $storeCommission - $discount, 2));

        if ($storeCommission <= 0 && $itemSubtotal > 0 && $store) {
            $storeCommission = $this->earnings->computeCommission($store, $itemSubtotal);
            if ($order->store_net_amount === null) {
                $storeNet = max(0, round($itemSubtotal - $storeCommission - $discount, 2));
            }
        }

        [$storeCommissionLabel, $storeCommissionSource] = $this->storeCommissionMeta($store, $itemSubtotal, $storeCommission);

        // --- Admin ---
        $convenienceFee = round((float) ($order->convenience_fee ?? 0), 2);
        $serviceTax = round((float) ($order->service_tax ?? 0), 2);
        $adminTotal = round($storeCommission + $platformDelivery + $adminFromDriver + $convenienceFee, 2);

        return [
            'currency_symbol' => $symbol,
            'driver' => [
                'delivery_fee' => $deliveryFee,
                'driver_share_percent' => $driverSharePct,
                'platform_share_percent' => $platformSharePct,
                'gross_driver_share' => $grossDriver,
                'platform_delivery_share' => $platformDelivery,
                'admin_commission_from_driver' => $adminFromDriver,
                'admin_commission_from_driver_rate' => $driverCommissionRate,
                'admin_commission_from_driver_type' => $driverCommissionType === 1 ? 'percentage' : 'fixed',
                'admin_commission_formula' => $driverCommissionFormula,
                'subscription_commission_waived' => (bool) $subscribedWaived,
                'net_driver_earnings' => $netDriver,
                'driver_tips' => $tips,
                'driver_total_with_tips' => round($netDriver + $tips, 2),
                'steps' => [
                    'split' => "{$symbol}".number_format($deliveryFee, 2)
                        ." × {$driverSharePct}% / (".$driverSharePct.'+'.$platformSharePct.'%)'
                        ." = {$symbol}".number_format($grossDriver, 2)
                        ." to driver · {$platformSharePct}% = {$symbol}".number_format($platformDelivery, 2)
                        .' to platform',
                    'commission' => $subscribedWaived
                        ? "Admin commission waived (subscribed driver) → {$symbol}0.00"
                        : ("{$driverCommissionFormula} = {$symbol}".number_format($adminFromDriver, 2)),
                    'net' => "{$symbol}".number_format($grossDriver, 2)
                        .' − '."{$symbol}".number_format($adminFromDriver, 2)
                        .' = '."{$symbol}".number_format($netDriver, 2),
                    'total' => $tips > 0
                        ? ("{$symbol}".number_format($netDriver, 2)
                            .' + tips '."{$symbol}".number_format($tips, 2)
                            .' = '."{$symbol}".number_format($netDriver + $tips, 2))
                        : ("{$symbol}".number_format($netDriver, 2).' (no tips)'),
                ],
            ],
            'store' => [
                'item_subtotal' => $itemSubtotal,
                'admin_commission' => $storeCommission,
                'commission_label' => $storeCommissionLabel,
                'commission_source' => $storeCommissionSource,
                'discount' => $discount,
                'store_net' => $storeNet,
                'steps' => [
                    'start' => "Item subtotal = {$symbol}".number_format($itemSubtotal, 2),
                    'commission' => $storeCommissionLabel
                        ." → {$symbol}".number_format($storeCommission, 2).' to platform',
                    'discounts' => 'Discount '."{$symbol}".number_format($discount, 2),
                    'net' => "{$symbol}".number_format($itemSubtotal, 2)
                        .' − commission '."{$symbol}".number_format($storeCommission, 2)
                        .' − discount '."{$symbol}".number_format($discount, 2)
                        .' = '."{$symbol}".number_format($storeNet, 2),
                ],
            ],
            'admin' => [
                'from_store' => $storeCommission,
                'from_delivery_fee' => $platformDelivery,
                'from_driver' => $adminFromDriver,
                'convenience_fee' => $convenienceFee,
                'service_tax' => $serviceTax,
                'total_earnings' => $adminTotal,
                'steps' => [
                    'store' => "Commission on items = {$symbol}".number_format($storeCommission, 2),
                    'delivery' => "Platform share of delivery fee = {$symbol}"
                        .number_format($platformDelivery, 2),
                    'driver' => $subscribedWaived
                        ? 'Commission from driver waived (subscribed)'
                        : ("Commission from driver = {$symbol}".number_format($adminFromDriver, 2)),
                    'fees' => $convenienceFee > 0
                        ? ("Convenience fee = {$symbol}".number_format($convenienceFee, 2))
                        : 'No convenience fee on this order',
                    'total' => "{$symbol}".number_format($storeCommission, 2)
                        .' + '."{$symbol}".number_format($platformDelivery, 2)
                        .' + '."{$symbol}".number_format($adminFromDriver, 2)
                        .($convenienceFee > 0 ? ' + '."{$symbol}".number_format($convenienceFee, 2) : '')
                        .' = '."{$symbol}".number_format($adminTotal, 2),
                ],
            ],
        ];
    }

    /** Admin commission taken from the driver's gross delivery share (waived for subscribed drivers). */
    private function adminCommissionFromDriver(float $grossDriverShare, ?Driver $driver): float
    {
        if ($grossDriverShare <= 0) {
            return 0.0;
        }

        $rate = (float) (get_settings('pharmacy_admin_commission_from_driver') ?: 0);
        $type = (int) (get_settings('pharmacy_admin_commission_type_from_driver') ?? 1);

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
     * @return array{0: string, 1: string} [label, source]
     */
    private function storeCommissionMeta(?PharmacyStore $store, float $subtotal, float $amount): array
    {
        $hasStoreOverride = $store
            && $store->admin_commission !== null
            && $store->admin_commission !== '';

        if ($hasStoreOverride) {
            $type = $store->commission_type;
            $value = (float) $store->admin_commission;
            $isPct = $type === 1 || $type === '1' || $type === 'percentage';
            $label = $isPct
                ? "{$value}% of item subtotal"
                : 'Fixed '.(get_settings('currency_symbol') ?: '₹').number_format($value, 2);

            return [$label, 'Store override'];
        }

        $type = (int) (get_settings('admin_commission_type_for_pharmacy_store') ?: 1);
        $value = (float) (get_settings('admin_commission_for_pharmacy_store') ?: 0);
        $label = $type === 1
            ? "{$value}% of item subtotal"
            : 'Fixed '.(get_settings('currency_symbol') ?: '₹').number_format($value, 2);

        if ($subtotal <= 0 && $amount <= 0) {
            $label = 'No commission';
        }

        return [$label, 'Pharmacy Settings'];
    }

    /**
     * Pharmacy settings that affect matching / pricing / commissions (current config snapshot).
     *
     * @return array{historical: bool, notice: string, timezone: string, items: list<array<string, mixed>>}
     */
    public function appliedSettings(PharmacyOrder $order, ?RideRequest $trip = null, ?Driver $driver = null): array
    {
        $driver ??= $trip?->driverDetail;
        $items = [];

        $add = function (
            string $name,
            mixed $value,
            string $source,
            bool $applied,
            string $why
        ) use (&$items): void {
            if ($value === null || $value === '') {
                return;
            }
            $items[] = [
                'name' => $name,
                'value' => is_bool($value) ? ($value ? 'Yes' : 'No') : (string) $value,
                'source_module' => $source,
                'applied' => $applied,
                'why' => $why,
                'is_current_config' => true,
            ];
        };

        $driverShare = get_settings('pharmacy_delivery_fee_driver_share');
        $platformShare = get_settings('pharmacy_delivery_fee_platform_share');
        $adminFromDriver = get_settings('pharmacy_admin_commission_from_driver');
        $adminFromDriverType = (int) (get_settings('pharmacy_admin_commission_type_from_driver') ?? 1);
        $registerModule = get_settings('driver_register_module');
        $otpEnabled = (int) (get_settings('pharmacy_order_otp_enabled') ?: 0) === 1;
        $assignWhen = get_settings('pharmacy_driver_assign_when') ?: 'ready';
        $searchRadius = get_settings('pharmacy_driver_search_radius_km');
        $maxAttempts = get_settings('pharmacy_driver_search_max_attempts');

        $add('Delivery fee driver share %', $driverShare, 'Pharmacy Settings', true, 'Splits delivery fee to driver wallet/bill');
        $add('Delivery fee platform share %', $platformShare, 'Pharmacy Settings', true, 'Platform cut of delivery fee');
        $add(
            'Admin commission from driver',
            $adminFromDriverType === 1 ? ($adminFromDriver.'%') : $adminFromDriver,
            'Pharmacy Settings',
            true,
            $adminFromDriverType === 1 ? 'Percentage of gross driver delivery share' : 'Fixed amount from driver share'
        );
        $add('Driver register module', $registerModule ?: '—', 'Driver Settings', true, 'Subscription vs commission mode');
        $add(
            'Driver subscribed',
            (bool) ($driver?->is_subscribed),
            'Driver',
            (bool) ($driver?->is_subscribed),
            'Subscription can waive pharmacy admin commission from driver'
        );
        $add('Pharmacy order OTP', $otpEnabled, 'Pharmacy Settings', $otpEnabled, 'Customer delivery OTP gate');
        $add('Assign driver when', $assignWhen, 'Pharmacy Settings', true, 'ready = after store packs; accepted = after store accepts');
        $add('Driver search radius (km)', $searchRadius, 'Pharmacy Settings', true, 'Pharmacy matching radius');
        $add('Driver search max attempts', $maxAttempts, 'Pharmacy Settings', true, 'How many times dispatch retries before giving up');
        $add(
            'Pharmacy trips in taxi incentives / levels / leaderboard',
            false,
            'Pharmacy / Growth',
            false,
            'Pharmacy completions are excluded from taxi gamification, same as Food'
        );
        $add(
            'Order payment method',
            $order->payment_method?->value ?? (string) $order->payment_method,
            'Order',
            true,
            'How the customer paid'
        );
        $add(
            'Store delivery fee type',
            $order->store?->delivery_fee_type,
            'Store',
            true,
            'Store-level delivery fee calculation'
        );

        return [
            'historical' => true,
            'notice' => 'Values marked current are live Pharmacy Settings at view time and may differ from what applied when the order was placed.',
            'timezone' => $this->timezone($trip),
            'items' => $items,
        ];
    }
}
