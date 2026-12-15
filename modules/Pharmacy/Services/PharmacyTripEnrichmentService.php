<?php

namespace Modules\Pharmacy\Services;

use App\Models\Request\Request;
use Carbon\Carbon;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Enums\PharmacyPaymentMethod;
use Modules\Pharmacy\Models\PharmacyOrder;

/**
 * Enriches taxi Request payloads with pharmacy order/store/outcome fields for the driver
 * app — the same "nested payload on the generic trip response" pattern as Food's
 * FoodTripEnrichmentService, keyed as `pharmacy_delivery` instead of `food_delivery`.
 */
class PharmacyTripEnrichmentService
{
    /**
     * @return array<string, mixed>
     */
    public function enrich(Request $request): array
    {
        if ($request->transport_type !== 'pharmacy' || ! $request->pharmacy_order_id) {
            return [];
        }

        $order = PharmacyOrder::query()->with(['store', 'items.product'])->find($request->pharmacy_order_id);

        if (! $order) {
            return [];
        }

        $items = $order->items->map(fn ($item) => [
            'name' => $item->product?->name ?? 'Item',
            'quantity' => (int) $item->quantity,
            'price' => (float) $item->price,
        ])->values()->all();

        $pickedUp = $order->status === PharmacyOrderStatus::PickedUp || (bool) $request->is_trip_start;
        $prePickup = ! $pickedUp
            && in_array($order->status, [PharmacyOrderStatus::ReadyForPickup, PharmacyOrderStatus::DriverAssigned], true)
            && ! $order->status?->isTerminal();

        $contactSeconds = max(0, (int) (get_settings('pharmacy_fail_contact_seconds') ?: 360));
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

        $otpRequired = (int) get_settings('pharmacy_order_otp_enabled') === 1 && filled($order->otp);

        return [
            'pharmacy_order' => [
                'id' => $order->id,
                'order_no' => $order->order_no,
                'status' => $order->status->value,
                'status_label' => $order->status->label(),
                'otp' => $otpRequired ? (string) $order->otp : null,
                'otp_required' => $otpRequired,
                'notes' => $order->notes,
                'items' => $items,
                'total_price' => (float) $order->total_price,
                'payment_method' => $order->payment_method?->value,
                'is_cod' => $order->payment_method === PharmacyPaymentMethod::Cash,
                'is_paid' => (bool) $order->is_paid,
                'delivery_fee' => (float) $order->delivery_fee,
                'delivery_fee_driver_amount' => (float) $order->delivery_fee_driver_amount,
            ],
            'pharmacy_store' => [
                'id' => $order->store?->id,
                'name' => $order->store?->name,
                'address' => $order->store?->address,
                'latitude' => $order->store?->latitude,
                'longitude' => $order->store?->longitude,
            ],
            'pickup_type' => 'store',
            'drop_type' => 'customer',
            'otp_required' => $otpRequired,
            'pharmacy_outcomes_allowed' => $outcomes,
            'fail_contact_seconds' => $contactSeconds,
            'trip_started_at' => $startedAt?->toIso8601String(),
            'can_fail_delivery' => $canFail,
            'fail_delivery_available_in_seconds' => $failAvailableIn,
        ];
    }

    /** Coerce mixed datetime values to Carbon, or null when unparseable. */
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
