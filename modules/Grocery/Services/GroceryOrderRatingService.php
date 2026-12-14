<?php

namespace Modules\Grocery\Services;

use App\Models\Request\Request;
use App\Models\Request\RequestRating;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kreait\Firebase\Contract\Database;
use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Grocery\Models\GroceryOrder;
use Modules\Grocery\Models\GroceryOrderItem;
use Modules\Grocery\Models\GroceryOrderItemRating;
use Modules\Grocery\Models\GroceryOrderReview;
use Modules\Grocery\Models\GroceryStore;

/**
 * @group Grocery-Service-Order-Rating
 *
 * Customer rating form, submit/skip, and store/driver aggregate updates for the API.
 */
class GroceryOrderRatingService
{
    public function __construct(
        private readonly GroceryOrderTrackingService $trackingService,
        private readonly Database $database,
    ) {
    }

    /**
     * Whether the delivered order can still be rated by this user.
     */
    public function canRate(GroceryOrder $order, ?User $user = null): bool
    {
        if ($user && (int) $order->user_id !== (int) $user->id) {
            return false;
        }

        if ($order->user_rated) {
            return false;
        }

        $status = $order->status instanceof GroceryOrderStatus
            ? $order->status
            : GroceryOrderStatus::from($order->status);

        return $status === GroceryOrderStatus::Delivered;
    }

    /**
     * Payload for the post-delivery rating UI (store, driver, items, existing review).
     *
     * @return array<string, mixed>
     */
    public function buildRatingForm(GroceryOrder $order): array
    {
        $order->loadMissing(['store', 'items.product', 'review.itemRatings', 'trip.driverDetail.user']);

        $tracking = $this->trackingService->buildTracking($order);
        $review = $order->review;

        return [
            'order_id' => $order->id,
            'order_no' => $order->order_no,
            'can_rate' => $this->canRate($order),
            'user_rated' => (bool) $order->user_rated,
            'rated_at' => $order->rated_at?->toIso8601String(),
            'store' => $order->store ? [
                'id' => $order->store->id,
                'name' => $order->store->name,
                'logo_url' => $order->store->logo_url,
            ] : null,
            'driver' => $tracking && ($tracking['driver_id'] ?? null) ? [
                'id' => $tracking['driver_id'],
                'name' => $tracking['driver_name'],
                'image' => $tracking['driver_image'],
                'mobile' => $tracking['driver_mobile'],
                'request_id' => $tracking['request_id'],
            ] : null,
            'items' => $order->items->map(fn (GroceryOrderItem $line) => [
                'order_item_id' => (int) $line->id,
                'name' => $line->product?->name,
                'image_url' => $line->product?->image_url,
                'quantity' => (int) $line->quantity,
            ])->values()->all(),
            'existing_review' => $review ? [
                'skipped' => (bool) $review->skipped,
                'store_rating' => $review->store_rating,
                'store_comment' => $review->store_comment,
                'submitted_at' => $review->submitted_at?->toIso8601String(),
                'items' => $review->itemRatings->map(fn (GroceryOrderItemRating $itemRating) => [
                    'order_item_id' => (int) $itemRating->grocery_order_item_id,
                    'rating' => $itemRating->rating,
                    'comment' => $itemRating->comment,
                ])->values()->all(),
            ] : null,
        ];
    }

    /**
     * Persist store/item/driver ratings or skip when requested.
     *
     * @param  array<string, mixed>  $payload
     */
    public function submit(GroceryOrder $order, User $user, array $payload): GroceryOrder
    {
        if (! $this->canRate($order, $user)) {
            throw ValidationException::withMessages([
                'order' => 'This order cannot be rated.',
            ]);
        }

        if (! empty($payload['skip'])) {
            return $this->skip($order, $user);
        }

        return DB::transaction(function () use ($order, $user, $payload) {
            $order = GroceryOrder::query()->with(['items.product', 'store'])->lockForUpdate()->findOrFail($order->id);

            if ($order->user_rated) {
                throw ValidationException::withMessages([
                    'order' => 'You have already submitted feedback for this order.',
                ]);
            }

            $review = GroceryOrderReview::create([
                'grocery_order_id' => $order->id,
                'user_id' => $user->id,
                'grocery_store_id' => $order->grocery_store_id,
                'store_rating' => isset($payload['store_rating']) ? (int) $payload['store_rating'] : null,
                'store_comment' => $payload['store_comment'] ?? null,
                'skipped' => false,
                'submitted_at' => now(),
            ]);

            foreach ($payload['items'] ?? [] as $itemPayload) {
                if (empty($itemPayload['order_item_id']) || empty($itemPayload['rating'])) {
                    continue;
                }

                $orderItem = $order->items->firstWhere('id', (int) $itemPayload['order_item_id']);
                if (! $orderItem) {
                    throw ValidationException::withMessages([
                        'items' => 'One or more rated items do not belong to this order.',
                    ]);
                }

                GroceryOrderItemRating::create([
                    'grocery_order_review_id' => $review->id,
                    'grocery_order_item_id' => $orderItem->id,
                    'grocery_product_id' => $orderItem->grocery_product_id,
                    'rating' => (int) $itemPayload['rating'],
                    'comment' => $itemPayload['comment'] ?? null,
                ]);
            }

            if (! empty($payload['driver_rating']) && $order->request_id) {
                $this->rateDriver(
                    $order,
                    $user,
                    (int) $payload['driver_rating'],
                    $payload['driver_comment'] ?? null
                );
            }

            if ($review->store_rating !== null && $order->store) {
                $this->aggregateStoreRating($order->store);
            }

            $order->update([
                'user_rated' => true,
                'rated_at' => now(),
                'status' => GroceryOrderStatus::Rated,
            ]);

            return $order->fresh(['store', 'items.product', 'review.itemRatings']);
        });
    }

    /**
     * Mark the order as rated without scores (user skipped feedback).
     */
    public function skip(GroceryOrder $order, User $user): GroceryOrder
    {
        if (! $this->canRate($order, $user)) {
            throw ValidationException::withMessages([
                'order' => 'This order cannot be rated.',
            ]);
        }

        return DB::transaction(function () use ($order, $user) {
            $order = GroceryOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->user_rated) {
                throw ValidationException::withMessages([
                    'order' => 'You have already submitted feedback for this order.',
                ]);
            }

            GroceryOrderReview::create([
                'grocery_order_id' => $order->id,
                'user_id' => $user->id,
                'grocery_store_id' => $order->grocery_store_id,
                'skipped' => true,
                'submitted_at' => now(),
            ]);

            $order->update([
                'user_rated' => true,
                'rated_at' => now(),
                'status' => GroceryOrderStatus::Rated,
            ]);

            return $order->fresh(['store', 'items.product', 'review.itemRatings']);
        });
    }

    /**
     * Write driver RequestRating and update driver aggregate rating.
     */
    public function rateDriver(GroceryOrder $order, User $user, int $rating, ?string $comment): void
    {
        if (! $order->request_id) {
            return;
        }

        $request = Request::query()->find($order->request_id);
        if (! $request || (int) $request->user_id !== (int) $user->id || $request->user_rated) {
            return;
        }

        $driver = $request->driverDetail;
        if (! $driver) {
            return;
        }

        RequestRating::create([
            'user_id' => $user->id,
            'driver_id' => $driver->id,
            'request_id' => $request->id,
            'rating' => $rating,
            'comment' => $comment,
            'user_rating' => true,
            'driver_rating' => false,
        ]);

        $driverUser = $driver->user;
        if ($driverUser) {
            $ratingTotal = ($driverUser->rating_total + $rating);
            $noOfRatings = ($driverUser->no_of_ratings + 1);
            $calculatedRating = round($ratingTotal / $noOfRatings, 2);
            $driverUser->update([
                'rating' => $calculatedRating,
                'rating_total' => $ratingTotal,
                'no_of_ratings' => $noOfRatings,
            ]);
        }

        $request->update(['user_rated' => true]);

        if ($request->user_rated && $request->driver_rated) {
            $this->database->getReference('SOS/'.$request->id)->remove();
            $this->database->getReference('requests/'.$request->id)->remove();
        }
    }

    /**
     * Recompute store average rating from non-skipped reviews.
     */
    public function aggregateStoreRating(GroceryStore $store): void
    {
        $stats = GroceryOrderReview::query()
            ->where('grocery_store_id', $store->id)
            ->where('skipped', false)
            ->whereNotNull('store_rating')
            ->selectRaw('AVG(store_rating) as avg_rating, COUNT(*) as rating_count')
            ->first();

        $store->update([
            'rating' => round((float) ($stats->avg_rating ?? 0), 2),
            'rating_count' => (int) ($stats->rating_count ?? 0),
        ]);
    }
}
