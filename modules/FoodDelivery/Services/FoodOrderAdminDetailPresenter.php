<?php

namespace Modules\FoodDelivery\Services;

use App\Models\Admin\Driver;
use App\Models\Request\Request as RideRequest;
use Carbon\Carbon;
use Modules\FoodDelivery\Models\FoodOrder;

/**
 * Builds admin food-order detail extras: timezone-formatted timeline,
 * driver earnings split, and applied food settings (taxi dossier parity).
 */
class FoodOrderAdminDetailPresenter
{
    /**
     * Admin-user timezone with fallbacks (same as RideDossierService).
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
    public function timeline(FoodOrder $order, ?RideRequest $trip = null): array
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
     * Driver / store / admin earnings breakdown for food delivery (admin UI calculators).
     *
     * @return array<string, mixed>
     */
    public function earningsSplit(FoodOrder $order, ?RideRequest $trip = null, ?Driver $driver = null): array
    {
        $bill = $trip?->requestBill;
        $driver ??= $trip?->driverDetail;
        $store = $order->store;
        $billBuilder = app(FoodRequestBillBuilder::class);

        $symbol = $trip?->requested_currency_symbol
            ?? get_settings('currency_symbol')
            ?? '₹';

        $deliveryFee = round((float) ($order->delivery_fee ?? 0), 2);
        $grossDriver = round((float) ($order->delivery_fee_driver_amount ?? 0), 2);
        $platformDelivery = round((float) ($order->delivery_fee_platform_amount ?? 0), 2);

        // Derive split if settlement columns are empty (pre-settlement / legacy).
        if ($deliveryFee > 0 && $grossDriver <= 0 && $platformDelivery <= 0) {
            $split = app(StoreEarningsService::class)->computeDeliveryFeeSplit($deliveryFee);
            $grossDriver = $split['driver'];
            $platformDelivery = $split['platform'];
        }

        // Authoritative net = same formula as wallet credit / COD retention (not stale bill alone).
        $adminFromDriver = $billBuilder->adminCommissionFromDriver($grossDriver, $driver);
        $netDriver = max(0, round($grossDriver - $adminFromDriver, 2));
        $tips = (float) ($bill?->tips ?? $bill?->driver_total_tips ?? 0);

        $driverCommissionRate = (float) (get_settings('food_admin_commission_from_driver') ?: 0);
        $driverCommissionType = (int) (get_settings('food_admin_commission_type_from_driver') ?? 1);
        $driverSharePct = (float) (get_settings('food_delivery_fee_driver_share') ?: 80);
        $platformSharePct = (float) (get_settings('food_delivery_fee_platform_share') ?: 20);

        $subscribedWaived = $driver
            && (bool) $driver->is_subscribed
            && get_settings('driver_register_module') !== 'commission';

        $driverCommissionFormula = $subscribedWaived
            ? '0 (waived — driver is subscribed)'
            : ($driverCommissionType === 1
                ? "{$driverCommissionRate}% × {$symbol}".number_format($grossDriver, 2)
                : "Fixed {$symbol}".number_format($driverCommissionRate, 2));

        // --- Store ---
        $foodSubtotal = round((float) ($order->store_price ?: $order->base_price ?: 0), 2);
        $storeCommission = round((float) ($order->admin_commission_amount ?? 0), 2);
        $promoDiscount = round((float) ($order->promo_discount_amount ?? $order->discount ?? 0), 2);
        $offerDiscount = round((float) ($order->offer_discount_amount ?? 0), 2);

        // Prefer persisted net; otherwise recompute the settlement formula.
        $storeNet = $order->store_net_amount !== null
            ? round((float) $order->store_net_amount, 2)
            : max(0, round($foodSubtotal - $storeCommission - $promoDiscount - $offerDiscount, 2));

        // If commission not finalized yet, show what StoreEarningsService would take.
        if ($storeCommission <= 0 && $foodSubtotal > 0 && $store) {
            $storeCommission = app(StoreEarningsService::class)->computeCommission($store, $foodSubtotal);
            if ($order->store_net_amount === null) {
                $storeNet = max(0, round($foodSubtotal - $storeCommission - $promoDiscount - $offerDiscount, 2));
            }
        }

        [$storeCommissionLabel, $storeCommissionSource] = $this->storeCommissionMeta($store, $foodSubtotal, $storeCommission);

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
                'food_subtotal' => $foodSubtotal,
                'admin_commission' => $storeCommission,
                'commission_label' => $storeCommissionLabel,
                'commission_source' => $storeCommissionSource,
                'promo_discount' => $promoDiscount,
                'offer_discount' => $offerDiscount,
                'store_net' => $storeNet,
                'steps' => [
                    'start' => "Food items subtotal = {$symbol}".number_format($foodSubtotal, 2),
                    'commission' => $storeCommissionLabel
                        ." → {$symbol}".number_format($storeCommission, 2).' to platform',
                    'discounts' => 'Promo '."{$symbol}".number_format($promoDiscount, 2)
                        .' + offer '."{$symbol}".number_format($offerDiscount, 2),
                    'net' => "{$symbol}".number_format($foodSubtotal, 2)
                        .' − commission '."{$symbol}".number_format($storeCommission, 2)
                        .' − discounts '."{$symbol}".number_format($promoDiscount + $offerDiscount, 2)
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
                    'store' => "Commission on food = {$symbol}".number_format($storeCommission, 2),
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

    /**
     * @return array{0: string, 1: string} [label, source]
     */
    private function storeCommissionMeta(?\Modules\FoodDelivery\Models\FoodStore $store, float $subtotal, float $amount): array
    {
        $hasStoreOverride = $store
            && $store->admin_commission !== null
            && $store->admin_commission !== '';

        if ($hasStoreOverride) {
            $type = $store->commission_type;
            $value = (float) $store->admin_commission;
            $isPct = $type === 1 || $type === '1' || $type === 'percentage';
            $label = $isPct
                ? "{$value}% of food subtotal"
                : 'Fixed '.(get_settings('currency_symbol') ?: '₹').number_format($value, 2);

            return [$label, 'Store override'];
        }

        $type = (int) (get_settings('admin_commission_type_for_store') ?: 1);
        $value = (float) (get_settings('admin_commission_for_store') ?: 0);
        $label = $type === 1
            ? "{$value}% of food subtotal"
            : 'Fixed '.(get_settings('currency_symbol') ?: '₹').number_format($value, 2);

        if ($subtotal <= 0 && $amount <= 0) {
            $label = 'No commission';
        }

        return [$label, 'Food Settings'];
    }

    /**
     * Food settings that affect matching / pricing / commissions (current config snapshot).
     *
     * @return array{historical: bool, notice: string, items: list<array{name: string, value: mixed, source_module: string, applied: bool, why: string, is_current_config: bool}>}
     */
    public function appliedSettings(FoodOrder $order, ?RideRequest $trip = null, ?Driver $driver = null): array
    {
        $driver ??= $trip?->driverDetail;
        $items = [];

        $add = function (
            string $name,
            mixed $value,
            string $source,
            bool $applied,
            string $why,
            bool $isCurrent = true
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
                'is_current_config' => $isCurrent,
            ];
        };

        $driverShare = get_settings('food_delivery_fee_driver_share');
        $platformShare = get_settings('food_delivery_fee_platform_share');
        $adminFromDriver = get_settings('food_admin_commission_from_driver');
        $adminFromDriverType = (int) (get_settings('food_admin_commission_type_from_driver') ?? 1);
        $registerModule = get_settings('driver_register_module');
        $otpEnabled = (int) (get_settings('food_order_otp_enabled') ?: 0) === 1;
        $assignWhen = get_settings('food_driver_assign_when') ?: 'ready';
        $searchRadius = get_settings('food_driver_search_radius_km');
        $surgeEnabled = (int) (get_settings('food_delivery_fee_surge_enabled') ?: 0) === 1;
        $surgeMult = get_settings('food_delivery_fee_surge_multiplier');
        $codLimit = get_settings('food_cod_outstanding_limit');
        $codBlock = (int) (get_settings('food_cod_block_on_limit') ?: 0) === 1;

        $add('Delivery fee driver share %', $driverShare, 'Food Settings', true, 'Splits delivery fee to driver wallet/bill');
        $add('Delivery fee platform share %', $platformShare, 'Food Settings', true, 'Platform cut of delivery fee');
        $add(
            'Admin commission from driver',
            $adminFromDriverType === 1 ? ($adminFromDriver.'%') : $adminFromDriver,
            'Food Settings',
            true,
            $adminFromDriverType === 1 ? 'Percentage of gross driver delivery share' : 'Fixed amount from driver share'
        );
        $add('Driver register module', $registerModule ?: '—', 'Driver Settings', true, 'Subscription vs commission mode');
        $add(
            'Driver subscribed',
            (bool) ($driver?->is_subscribed),
            'Driver',
            (bool) ($driver?->is_subscribed),
            'Subscription can waive food admin commission from driver'
        );
        $add('Food order OTP', $otpEnabled, 'Food Settings', $otpEnabled, 'Customer delivery OTP gate');
        $add('Assign driver when', $assignWhen, 'Food Settings', true, 'ready = after kitchen ready; accepted = after store accept');
        $add('Driver search radius (km)', $searchRadius, 'Food Settings', true, 'Food matching radius');
        $add('Delivery fee surge enabled', $surgeEnabled, 'Food Settings', $surgeEnabled, 'Multiplier on delivery fee at quote time');
        if ($surgeEnabled) {
            $add('Delivery fee surge multiplier', $surgeMult, 'Food Settings', true, 'Applied when surge is on');
        }
        $add('COD outstanding limit', $codLimit, 'Food Settings', $codBlock, 'Blocks COD matching when exceeded');
        $add('COD block on limit', $codBlock, 'Food Settings', $codBlock, 'Whether matching enforces COD outstanding');
        $add(
            'Food trips in taxi incentives / levels / leaderboard',
            false,
            'Food / Growth',
            false,
            'Food completions are excluded from taxi gamification'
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
            'notice' => 'Values marked current are live Food Settings at view time and may differ from what applied when the order was placed.',
            'timezone' => $this->timezone($trip),
            'items' => $items,
        ];
    }
}
