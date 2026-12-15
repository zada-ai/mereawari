<?php

namespace Modules\Courier\Support;

use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierParcel;
use Modules\Courier\Models\CourierStop;

/**
 * @group Courier-Support-Presenter
 *
 * JSON shape of a courier job for the driver app. Never exposes stop OTPs: the delivery
 * code belongs to the recipient, and the driver must ask for it.
 */
class CourierJobPresenter
{
    /** Compact card for the pool list. */
    public static function card(CourierOrder $order): array
    {
        $order->loadMissing(['stops', 'parcels', 'returnOf:id,order_no']);

        return [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'status' => $order->status,
            'is_return' => $order->isReturnJob(),
            'return_of_no' => $order->returnOf?->order_no,
            'service_level' => $order->service_level,
            'scheduled_at' => $order->scheduled_at?->toIso8601String(),
            'distance_to_pickup_km' => $order->getAttribute('pickup_distance_km'),
            'route_distance_km' => (float) $order->distance_km,
            'stop_count' => $order->stops->count(),
            'parcel_count' => $order->parcels->count(),
            'has_fragile' => $order->parcels->contains('is_fragile', true),
            'driver_amount' => (float) $order->driver_amount,
            'cod_amount' => (float) $order->cod_amount,
            'pickup_address' => $order->stops->firstWhere('type', 'pickup')?->address,
            'last_dropoff_address' => $order->stops->where('type', 'dropoff')->last()?->address,
            'pool_expires_at' => $order->pool_expires_at?->toIso8601String(),
        ];
    }

    /** One line of the driver's history (a finished job). `earned` is what the job actually paid them. */
    public static function historyRow(CourierOrder $order): array
    {
        $order->loadMissing(['stops', 'parcels', 'rating', 'returnOf:id,order_no']);
        $completed = $order->status === 'completed';

        return [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'status' => $order->status,
            'is_return' => $order->isReturnJob(),
            'return_of_no' => $order->returnOf?->order_no,
            'ended_at' => ($order->cancelled_at ?? $order->settled_at ?? $order->updated_at)?->toIso8601String(),
            'cancelled_by' => $order->status === 'cancelled' ? $order->cancelled_by : null,
            'stop_count' => $order->stops->count(),
            'parcel_count' => $order->parcels->count(),
            'delivered_parcels' => $order->parcels->where('status', 'delivered')->count(),
            'pickup_address' => $order->stops->firstWhere('type', 'pickup')?->address,
            'last_dropoff_address' => $order->stops->where('type', 'dropoff')->last()?->address,
            'payment_method' => $order->payment_method,
            'cod_amount' => (float) $order->cod_amount,
            'callout_fee' => (float) $order->callout_fee,
            'customer_fee_charged' => (float) $order->cancellation_fee > 0,
            'earned' => $completed ? (float) $order->driver_amount : (float) $order->callout_fee,
            // Only a tip that has actually reached the driver's wallet (a held one is not theirs yet).
            'tip' => $order->tip_status === 'paid' ? (float) $order->tip_amount : 0.0,
            'rating' => $order->rating && ! $order->rating->skipped ? [
                'stars' => (int) $order->rating->rating,
                'comment' => $order->rating->comment,
                'tags' => $order->rating->tags ?? [],
            ] : null,
        ];
    }

    /** Full detail for a job the driver holds. */
    public static function detail(CourierOrder $order): array
    {
        $order->loadMissing(['stops.proofs', 'parcels.category.translations', 'returnOf:id,order_no']);

        return [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'status' => $order->status,
            // Parcels the driver is carrying back to the sender after a failed delivery.
            'is_return' => $order->isReturnJob(),
            'return_of_no' => $order->returnOf?->order_no,
            'service_level' => $order->service_level,
            'scheduled_at' => $order->scheduled_at?->toIso8601String(),
            'distance_km' => (float) $order->distance_km,
            'driver_amount' => (float) $order->driver_amount,
            'payment_method' => $order->payment_method,
            'payer' => $order->payer,
            'cod_amount' => (float) $order->cod_amount,
            'cod_collected' => (bool) $order->cod_collected,
            // Paid to the driver when the job failed for a customer-side reason after they turned up.
            'callout_fee' => (float) $order->callout_fee,
            // Who ended a cancelled job (customer | dispatcher | system); null otherwise.
            'cancelled_by' => $order->status === 'cancelled' ? $order->cancelled_by : null,
            // The customer was charged for cancelling. Information only: the fee is the platform's, and its amount is not shown.
            'customer_fee_charged' => (float) $order->cancellation_fee > 0,
            'pod_requirements' => $order->pod_requirements,
            'notes' => $order->notes,
            'stops' => $order->stops->map(fn (CourierStop $s) => self::stop($s, $order))->values()->all(),
            'parcels' => $order->parcels->map(fn (CourierParcel $p) => [
                'id' => $p->id,
                'pickup_stop_id' => $p->pickup_stop_id,
                'dropoff_stop_id' => $p->dropoff_stop_id,
                'description' => $p->description,
                'category' => $p->category?->translated()['name'] ?? null,
                'weight_kg' => $p->weight_kg !== null ? (float) $p->weight_kg : null,
                'is_fragile' => (bool) $p->is_fragile,
                'status' => $p->status,
            ])->values()->all(),
        ];
    }

    public static function stop(CourierStop $s, CourierOrder $order): array
    {
        return [
            'id' => $s->id,
            'type' => $s->type,
            'sequence' => $s->sequence,
            'driver_sequence' => $s->driver_sequence,
            'address' => $s->address,
            'latitude' => (float) $s->latitude,
            'longitude' => (float) $s->longitude,
            'contact_name' => $s->contact_name,
            'contact_mobile' => $s->contact_mobile,
            'instructions' => $s->instructions,
            'status' => $s->status,
            'arrived_at' => $s->arrived_at?->toIso8601String(),
            // Whether the phone's position put them at the stop. Call-out fees need this to be true.
            'arrival_verified' => (bool) $s->arrival_verified,
            'arrival_distance_m' => $s->arrival_distance_m,
            'arrival_check' => $s->arrival_check,
            'completed_at' => $s->completed_at?->toIso8601String(),
            'failure_reason_code' => $s->failure_reason_code,
            'cod_amount' => (float) $s->cod_amount,
            // A pickup only asks for proof when the stop itself says so (a handover code from the sender, e.g. the marketplace).
            'required_proof' => $s->type === 'dropoff' ? ($s->pod_requirements ?? $order->pod_requirements) : (! empty($s->pod_requirements['otp']) ? $s->pod_requirements : null),
        ];
    }
}
