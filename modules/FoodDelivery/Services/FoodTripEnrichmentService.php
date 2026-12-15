<?php

namespace Modules\FoodDelivery\Services;

use App\Base\Constants\Taxi\PaymentType;
use App\Models\Request\Request;
use Carbon\Carbon;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Enums\FoodPaymentMethod;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Services\MenuPricingService;

/**
 * Enriches taxi Request payloads with food order / store / outcome fields for the driver app.
 */
class FoodTripEnrichmentService
{
    /**
     * Return food-specific fields for a Request when transport_type is food; empty array otherwise.
     *
     * @return array<string, mixed>
     */
    public function enrich(Request $request): array
    {
        if ($request->transport_type !== 'food' || ! $request->food_order_id) {
            return [];
        }

        $order = FoodOrder::query()
            ->with(['store', 'items.menuItem'])
            ->find($request->food_order_id);

        if (! $order) {
            return [];
        }

        $items = $order->items->map(fn ($item) => [
            'name' => $item->menuItem?->name ?? 'Item',
            'quantity' => (int) $item->quantity,
            'price' => (float) $item->price,
            'variant_labels' => $item->variant_labels ?? ($item->menuItem && is_array($item->variations) ? app(MenuPricingService::class)->variantLabels($item->menuItem, $item->variations) : []),
            'addon_labels' => $item->addon_labels ?? ($item->menuItem && is_array($item->variations) ? app(MenuPricingService::class)->addonLabels($item->menuItem, $item->variations) : []),
        ])->values()->all();

        $contactSeconds = max(0, (int) (get_settings('food_fail_contact_seconds') ?: 360));
        $pickedUp = $order->status === FoodOrderStatus::PickedUp || (bool) $request->is_trip_start;
        $prePickup = ! $pickedUp
            && in_array($order->status, [
                FoodOrderStatus::ReadyForPickup,
                FoodOrderStatus::DriverAssigned,
            ], true)
            && ! $order->status?->isTerminal();

        $startedAt = $this->asCarbon($request->trip_start_time);
        $canFail = false;
        $failAvailableIn = null;
        if ($pickedUp && ! $order->status?->isTerminal()) {
            if ($contactSeconds <= 0 || ! $startedAt) {
                $canFail = true;
            } else {
                $elapsed = $startedAt->diffInSeconds(now());
                $canFail = $elapsed >= $contactSeconds;
                $failAvailableIn = $canFail ? 0 : max(0, $contactSeconds - $elapsed);
            }
        }

        $outcomes = [];
        if ($prePickup) {
            $outcomes = ['redispatch', 'cancel_order'];
        } elseif ($pickedUp && ! $order->status?->isTerminal()) {
            $outcomes = ['fail_delivery'];
        }

        $otpRequired = (int) get_settings('food_order_otp_enabled') === 1
            && filled($order->otp);

        // Prefer order cash method; fall back to request cash when order opt is missing/wrong.
        $paymentOpt = (int) $order->payment_opt;
        if ($order->payment_method === FoodPaymentMethod::Cash) {
            $paymentOpt = PaymentType::CASH;
        } elseif ($paymentOpt !== PaymentType::CASH
            && (int) $request->payment_opt === PaymentType::CASH) {
            $paymentOpt = PaymentType::CASH;
        }

        $paymentMethod = $order->payment_method instanceof FoodPaymentMethod
            ? $order->payment_method->value
            : (is_string($order->payment_method) ? $order->payment_method : null);

        return [
            'food_order' => [
                'id' => $order->id,
                'order_no' => $order->order_no,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                // User app on-ride sheet reads this for "Delivery OTP".
                'otp' => $otpRequired ? (string) $order->otp : null,
                'otp_required' => $otpRequired,
                'notes' => $order->notes,
                'items' => $items,
                'total_price' => (float) $order->total_price,
                'payment_opt' => $paymentOpt,
                'payment_method' => $paymentMethod,
                'is_paid' => (bool) $order->is_paid,
                'delivery_fee' => (float) $order->delivery_fee,
                'delivery_fee_driver_amount' => (float) $order->delivery_fee_driver_amount,
            ],
            'food_store' => [
                'id' => $order->store?->id,
                'name' => $order->store?->name,
                'address' => $order->store?->address,
                'phone' => $order->store?->phone,
                'latitude' => $order->store?->latitude,
                'longitude' => $order->store?->longitude,
            ],
            'pickup_type' => 'store',
            'drop_type' => 'customer',
            'otp_required' => $otpRequired,
            'food_outcomes_allowed' => $outcomes,
            'fail_contact_seconds' => $contactSeconds,
            'trip_started_at' => $startedAt?->toIso8601String(),
            'can_fail_delivery' => $canFail,
            'fail_delivery_available_in_seconds' => $failAvailableIn,
        ];
    }

    /**
     * Parse a trip timestamp into Carbon, or null when blank/unparseable.
     */
    private function asCarbon(mixed $value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value;
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }

        if (blank($value)) {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
