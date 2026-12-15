<?php

namespace Modules\Courier\Support;

use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierParcel;
use Modules\Courier\Models\CourierStop;

/**
 * @group Courier-Support-Customer-Presenter
 *
 * JSON shape of a courier job for the customer app. Unlike the driver payload this includes the
 * delivery codes (the customer shares them with recipients) but never driver-only money such as
 * platform share.
 */
class CourierCustomerPresenter
{
    /** Customer-facing stage, coarser than the internal status. */
    public static function stage(string $status): string
    {
        return match ($status) {
            CourierOrderStatus::PendingPayment->value => 'awaiting_payment',
            CourierOrderStatus::Placed->value, CourierOrderStatus::Pooled->value => 'searching',
            CourierOrderStatus::Assigned->value => 'driver_assigned',
            CourierOrderStatus::InProgress->value => 'in_transit',
            CourierOrderStatus::Completed->value => 'delivered',
            CourierOrderStatus::Cancelled->value => 'cancelled',
            CourierOrderStatus::Expired->value => 'no_driver',
            default => 'failed',
        };
    }

    public static function card(CourierOrder $o): array
    {
        $o->loadMissing(['stops', 'parcels.category.translations', 'driver', 'returnOf:id,order_no']);
        $firstParcel = $o->parcels->first();
        $showDriver = $o->driver && in_array($o->status, [
            CourierOrderStatus::Assigned->value, CourierOrderStatus::InProgress->value, CourierOrderStatus::Completed->value,
        ], true);

        return [
            'id' => $o->id,
            'order_no' => $o->order_no,
            'status' => $o->status,
            'stage' => self::stage($o->status),
            'service_level' => $o->service_level,
            'scheduled_at' => $o->scheduled_at?->toIso8601String(),
            'created_at' => $o->created_at?->toIso8601String(),
            'total_price' => (float) $o->total_price,
            'payment_method' => $o->payment_method,
            'is_paid' => (bool) $o->is_paid,
            // A prepaid fee that has been returned (cancelled, nobody came, or nothing was delivered).
            'refunded' => self::refunded($o),
            'stop_count' => $o->stops->count(),
            'done_stops' => $o->stops->where('status', 'completed')->count(),
            'parcel_count' => $o->parcels->count(),
            'pickup_address' => $o->stops->firstWhere('type', 'pickup')?->address,
            'last_dropoff_address' => $o->stops->where('type', 'dropoff')->last()?->address,
            'is_active' => ! $o->statusEnum()->isTerminal(),
            // What is being sent, for list rows: the first parcel's category, else its description.
            'first_item' => $firstParcel ? ($firstParcel->category?->translated()['name'] ?? ($firstParcel->description ?: null)) : null,
            // Who is bringing it (name, rating, plate only; the full card is on the order itself).
            'driver' => $showDriver ? [
                'name' => $o->driver->name,
                'vehicle_number' => $o->driver->car_number ?? null,
                'rating' => self::driverStats($o->driver)['rating'],
            ] : null,
            // A return job brings undelivered parcels back to the sender; it says which job it is for.
            'is_return' => $o->isReturnJob(),
            'return_of' => $o->isReturnJob() && $o->returnOf ? ['id' => $o->returnOf->id, 'order_no' => $o->returnOf->order_no] : null,
        ];
    }

    public static function detail(CourierOrder $o): array
    {
        $o->loadMissing(['stops', 'parcels.category.translations', 'driver', 'rating']);
        $showDriver = $o->driver && in_array($o->status, [
            CourierOrderStatus::Assigned->value, CourierOrderStatus::InProgress->value, CourierOrderStatus::Completed->value,
        ], true);

        // The order's own driver block (with mobile, photo, deliveries) replaces the light list-card one.
        $card = self::card($o);
        unset($card['driver']);

        return $card + [
            'distance_km' => (float) $o->distance_km,
            'pricing' => [
                'base_fare' => (float) $o->base_fare,
                'distance_fare' => (float) $o->distance_fare,
                'extra_stop_fare' => (float) $o->extra_stop_fare,
                'size_fare' => (float) $o->size_fare,
                'surcharge' => (float) $o->surcharge,
                'discount' => (float) $o->discount,
                'promo_code' => $o->promo_code,
                'service_tax' => (float) $o->service_tax,
                'total_price' => (float) $o->total_price,
            ],
            // What they were charged for cancelling after a driver took the job (already taken out of the refund),
            // and what cancelling right now would cost, so the app can say so before they confirm.
            'cancellation_fee' => (float) $o->cancellation_fee,
            'cancel_fee_now' => app(\Modules\Courier\Services\CourierCancellationFeeService::class)->feeFor($o),
            'payer' => $o->payer,
            'cod_amount' => (float) $o->cod_amount,
            'cod_collected' => (bool) $o->cod_collected,
            // What was credited back when some parcels did not arrive (only shown once it has been paid).
            'partial_refund' => $o->partial_refund_status === 'paid' ? [
                'amount' => (float) $o->partial_refund_amount,
                'parcels' => (int) $o->partial_refund_parcels,
                'refunded_at' => $o->partial_refunded_at?->toIso8601String(),
            ] : null,
            // Cash collected from recipients on the sender's behalf, and when it reaches their wallet.
            'cod_payout' => $o->cod_payout_status === null ? null : [
                'amount' => (float) $o->cod_payout_amount,
                // withheld/manual are internal; a sender only needs to know it is coming, or paid
                'status' => $o->cod_payout_status === 'paid' ? 'paid' : 'pending',
                'due_at' => $o->cod_payout_due_at?->toIso8601String(),
                'paid_out_at' => $o->cod_paid_out_at?->toIso8601String(),
            ],
            'pod_requirements' => $o->pod_requirements,
            'notes' => $o->notes,
            'can_cancel' => self::canCancel($o),
            // An online payment still to make: what is due and whether the app should offer to pay.
            'payment' => [
                'method' => $o->payment_method,
                'awaiting' => $o->status === CourierOrderStatus::PendingPayment->value,
                'amount_due' => $o->status === CourierOrderStatus::PendingPayment->value ? (float) $o->total_price : 0.0,
            ],
            'dispute' => self::dispute($o),
            // Why a cancelled job was cancelled, and by whom (customer | dispatcher | system).
            'cancellation' => $o->status === 'cancelled' ? [
                'by' => $o->cancelled_by,
                'reason_code' => $o->cancellation_reason_code,
                'reason_label' => app(\Modules\Courier\Services\CourierCancellationReasonService::class)->labelFor($o->cancellation_reason_code),
                'note' => $o->cancellation_note,
            ] : null,
            // On the job that failed: what happened to the parcels. On the return job itself: its fee.
            'return_job' => self::returnJob($o),
            'return_fee' => $o->isReturnJob() ? [
                'amount' => (float) $o->total_price,
                'status' => $o->return_fee_status, // cash | paid | unpaid | waived
                'due' => (float) $o->return_fee_due,
            ] : null,
            'tracking_url' => app(\Modules\Courier\Services\CourierTrackingService::class)->urlFor($o),
            'tip' => [
                'amount' => (float) $o->tip_amount,
                'status' => $o->tip_status, // null | held | paid | refunded
                'can_tip' => app(\Modules\Courier\Services\CourierTipService::class)->canTip($o),
            ],
            'can_rate' => app(\Modules\Courier\Services\CourierRatingService::class)->canRate($o),
            'rating' => $o->rating && ! $o->rating->skipped ? [
                'stars' => (int) $o->rating->rating,
                'comment' => $o->rating->comment,
                'tags' => $o->rating->tags ?? [],
            ] : null,
            'driver' => $showDriver ? [
                'name' => $o->driver->name,
                'mobile' => $o->driver->mobile,
                'vehicle_number' => $o->driver->car_number ?? null,
            ] + self::driverStats($o->driver) : null,
            'stops' => $o->stops->map(fn (CourierStop $s) => [
                'id' => $s->id,
                'type' => $s->type,
                'sequence' => $s->sequence,
                'address' => $s->address,
                'latitude' => (float) $s->latitude,
                'longitude' => (float) $s->longitude,
                'contact_name' => $s->contact_name,
                'contact_mobile' => $s->contact_mobile,
                'instructions' => $s->instructions,
                'status' => $s->status,
                // Customers hand this code to the recipient. Only shown while it can still be used.
                'delivery_code' => ($s->type === 'dropoff' && $s->status !== 'completed' && ! $o->statusEnum()->isTerminal()) ? $s->otp : null,
                'cod_amount' => (float) $s->cod_amount,
                'completed_at' => $s->completed_at?->toIso8601String(),
                'failure_reason_code' => $s->failure_reason_code,
            ])->values()->all(),
            'parcels' => $o->parcels->map(fn (CourierParcel $p) => [
                'id' => $p->id,
                'pickup_stop_id' => $p->pickup_stop_id,
                'dropoff_stop_id' => $p->dropoff_stop_id,
                'description' => $p->description,
                'category' => $p->category?->translated()['name'] ?? null,
                'category_id' => $p->category_id,
                'category_fare' => (float) $p->category_fare,
                'weight_kg' => $p->weight_kg !== null ? (float) $p->weight_kg : null,
                'is_fragile' => (bool) $p->is_fragile,
                'status' => $p->status,
            ])->values()->all(),
            'timeline' => self::timeline($o),
        ];
    }

    /** Whether a problem can still be reported, and the report and its outcome once there is one. */
    public static function dispute(CourierOrder $o): array
    {
        $service = app(\Modules\Courier\Services\CourierDisputeService::class);
        $d = $service->find($o);

        return [
            'can_report' => $service->canReport($o),
            'report_until' => $o->status === CourierOrderStatus::Completed->value ? $service->windowEndsAt($o)?->toIso8601String() : null,
            'report' => $d ? [
                'reason_code' => $d->reason_code,
                'note' => $d->note,
                'photos' => $d->photoUrls(),
                'status' => $d->status,
                'refunded' => $d->status === 'approved' ? (float) $d->resolution_amount : 0.0,
                'admin_note' => $d->status === 'open' ? null : $d->admin_note,
                'created_at' => $d->created_at?->toIso8601String(),
                'resolved_at' => $d->resolved_at?->toIso8601String(),
            ] : null,
        ];
    }

    public static function refunded(CourierOrder $o): bool
    {
        return $o->payment_method === 'wallet'
            && ! $o->is_paid
            && in_array($o->status, [CourierOrderStatus::Cancelled->value, CourierOrderStatus::Expired->value, CourierOrderStatus::Failed->value], true);
    }

    /** Cancellable until a stop is completed (parcels are then in transit). */
    public static function canCancel(CourierOrder $o): bool
    {
        return ! $o->statusEnum()->isTerminal() && ! $o->stops->contains('status', 'completed');
    }

    /** @return list<array{key: string, at: ?string}> */
    /** The return job made for this job, if any: where it stands, what it costs, and the code the sender gives the driver. */
    public static function returnJob(CourierOrder $o): ?array
    {
        if ($o->isReturnJob()) {
            return null;
        }
        $job = $o->returnJobs()->with('stops')->latest()->first();
        if (! $job) {
            return null;
        }

        return [
            'id' => $job->id,
            'order_no' => $job->order_no,
            'state' => self::returnState($job),
            'fee' => (float) $job->total_price,
            'fee_status' => $job->return_fee_status,
            'fee_due' => (float) $job->return_fee_due,
            'codes' => $job->stops->where('type', 'dropoff')->pluck('otp')->filter()->values()->all(),
        ];
    }

    /** returning | returned | failed */
    public static function returnState(CourierOrder $job): string
    {
        return match ($job->status) {
            'completed' => 'returned',
            'failed', 'cancelled', 'expired' => 'failed',
            default => 'returning',
        };
    }

    public static function timeline(CourierOrder $o): array
    {
        $events = [['key' => 'placed', 'at' => $o->created_at?->toIso8601String()]];

        if ($o->claimed_at) {
            $events[] = ['key' => 'driver_assigned', 'at' => $o->claimed_at->toIso8601String()];
        }
        foreach ($o->stops->whereNotNull('completed_at')->sortBy('completed_at') as $s) {
            // A cancellation closes the stops it left open; that is the cancellation, not a failed delivery.
            if ($o->cancelled_at && $s->status !== 'completed') {
                continue;
            }
            $events[] = ['key' => $s->type.'_'.($s->status === 'completed' ? 'done' : 'failed'), 'at' => $s->completed_at->toIso8601String(), 'stop_id' => $s->id];
        }
        if ($o->cancelled_at) {
            $events[] = ['key' => 'cancelled', 'at' => $o->cancelled_at->toIso8601String()];
        }

        // Parcels sent back to the sender after a failed delivery.
        foreach ($o->isReturnJob() ? [] : $o->returnJobs()->oldest()->get() as $job) {
            $events[] = ['key' => 'return_started', 'at' => $job->created_at?->toIso8601String()];
            $state = self::returnState($job);
            if ($state !== 'returning') {
                $events[] = ['key' => $state === 'returned' ? 'returned' : 'return_failed', 'at' => ($job->settled_at ?? $job->updated_at)?->toIso8601String()];
            }
        }

        return $events;
    }
    /**
     * What the customer sees on the driver card: this driver's courier-only rating (skips don't count),
     * how many courier jobs they have delivered, and their photo.
     *
     * @return array{rating: array{average: float, count: int}|null, deliveries: int, photo_url: string|null}
     */
    private static function driverStats(\App\Models\Admin\Driver $driver): array
    {
        $ratings = \Modules\Courier\Models\CourierOrderRating::query()
            ->where('driver_id', $driver->id)
            ->where('skipped', false)
            ->selectRaw('avg(rating) as average, count(*) as total')
            ->first();

        $count = (int) ($ratings->total ?? 0);

        return [
            'rating' => $count > 0 ? ['average' => round((float) $ratings->average, 1), 'count' => $count] : null,
            'deliveries' => CourierOrder::query()
                ->where('claimed_by_driver_id', $driver->id)
                ->where('status', \Modules\Courier\Enums\CourierOrderStatus::Completed->value)
                ->count(),
            'photo_url' => $driver->profile_picture ?: null,
        ];
    }
}
