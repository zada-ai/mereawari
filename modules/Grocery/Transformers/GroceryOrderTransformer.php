<?php

namespace Modules\Grocery\Transformers;

use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Grocery\Models\GroceryOrder;
use Modules\Grocery\Services\GroceryCancellationService;
use Modules\Grocery\Services\GroceryOrderTrackingService;

/**
 * @group Grocery-Transformer-Order
 *
 * Builds order detail payload (status, totals, tracking, store, items) for the customer API.
 */
class GroceryOrderTransformer
{
    public function __construct(
        private readonly GroceryOrderTrackingService $trackingService,
        private readonly GroceryCancellationService $cancellations,
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function transform(GroceryOrder $order): array
    {
        $order->loadMissing(['store', 'items.product', 'user', 'trip.driverDetail.user', 'trip.driverDetail.vehicleType', 'review.itemRatings']);

        $status = $order->status instanceof GroceryOrderStatus ? $order->status : GroceryOrderStatus::from($order->status);

        $canCancel = ! $status->isCancelled() && ! $status->isTerminal() && $this->cancellations->canCustomerCancel($order);

        return [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'status' => $status->value,
            'status_label' => $status->label(),
            'can_cancel' => $canCancel,
            'cancellation_stage' => $order->cancellation_stage,
            'cancellation_reason_code' => $order->cancellation_reason_code,
            'user_rated' => (bool) $order->user_rated,
            'rated_at' => $order->rated_at?->toIso8601String(),
            'can_rate' => $status === GroceryOrderStatus::Delivered && ! $order->user_rated,
            'rating_summary' => $this->buildRatingSummary($order),
            'is_paid' => (bool) $order->is_paid,
            'payment_method' => $order->payment_method?->value,
            'refund_status' => $order->refund_status ?? 'none',
            'cancellation_fee' => (float) ($order->cancellation_fee ?? 0),
            'refunded_at' => $order->refunded_at?->toIso8601String(),
            'total_price' => (float) $order->total_price,
            'delivery_fee' => (float) $order->delivery_fee,
            'service_tax' => (float) $order->service_tax,
            'convenience_fee' => (float) $order->convenience_fee,
            'discount' => (float) $order->discount,
            'base_price' => (float) $order->base_price,
            'delivery_address' => $order->delivery_address,
            'delivery_lat' => $order->delivery_lat,
            'delivery_lng' => $order->delivery_lng,
            'notes' => $order->notes,
            'otp' => $order->otp,
            'request_id' => $order->request_id,
            'tracking' => $this->trackingService->buildTracking($order),
            'cancelled_at' => $order->cancelled_at?->toIso8601String(),
            'created_at' => $order->created_at?->toIso8601String(),
            'store' => $order->store ? [
                'id' => $order->store->id,
                'name' => $order->store->name,
                'slug' => $order->store->slug,
                'logo_url' => $order->store->logo_url,
                'address' => $order->store->address,
                'latitude' => $order->store->latitude !== null ? (float) $order->store->latitude : null,
                'longitude' => $order->store->longitude !== null ? (float) $order->store->longitude : null,
            ] : null,
            'items' => $order->items->map(fn ($line) => [
                'id' => $line->id,
                'name' => $line->product?->name,
                'image_url' => $line->product?->image_url,
                'quantity' => (int) $line->quantity,
                'unit_price' => (float) $line->base_price,
                'line_total' => (float) $line->price,
            ])->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function buildRatingSummary(GroceryOrder $order): ?array
    {
        if (! $order->user_rated || ! $order->review) {
            return null;
        }

        $review = $order->review;

        if ($review->skipped) {
            return [
                'skipped' => true,
                'stars' => null,
            ];
        }

        $stars = $review->store_rating;

        if ($stars === null && $review->relationLoaded('itemRatings') && $review->itemRatings->isNotEmpty()) {
            $stars = (int) round($review->itemRatings->avg('rating'));
        }

        $driverRating = null;
        if ($order->request_id) {
            $driverRating = \App\Models\Request\RequestRating::query()
                ->where('request_id', $order->request_id)
                ->where('user_rating', true)
                ->value('rating');
        }

        return [
            'skipped' => false,
            'stars' => $stars !== null ? (int) $stars : null,
            'store_rating' => $stars !== null ? (int) $stars : null,
            'driver_rating' => $driverRating !== null ? (int) $driverRating : null,
        ];
    }
}
