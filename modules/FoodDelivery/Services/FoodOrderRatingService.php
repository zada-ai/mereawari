<?php

namespace Modules\FoodDelivery\Services;

use App\Models\Request\Request;
use App\Models\Request\RequestRating;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Kreait\Firebase\Contract\Database;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodOrderItem;
use Modules\FoodDelivery\Models\FoodOrderItemRating;
use Modules\FoodDelivery\Models\FoodOrderReview;
use Modules\FoodDelivery\Models\FoodStore;

/**
 * @group Food-Service-Order-Rating
 *
 * Customer rating form, submit/skip, and store/driver aggregate updates for API / user-web.
 */
class FoodOrderRatingService
{
    /**
     * FoodOrderRatingService constructor.
     *
     * @param FoodOrderTrackingService $trackingService
     * @param FoodCustomerNotificationService $notifications
     * @param Database $database
     */
    public function __construct(
        private readonly FoodOrderTrackingService $trackingService,
        private readonly FoodCustomerNotificationService $notifications,
        private readonly Database $database,
    ) {
    }

    /**
     * Whether the delivered order can still be rated by this user.
     */
    public function canRate(FoodOrder $order, ?User $user = null): bool
    {
        if ($user && (int) $order->user_id !== (int) $user->id) {
            return false;
        }

        if ($order->user_rated) {
            return false;
        }

        $status = $order->status instanceof FoodOrderStatus
            ? $order->status
            : FoodOrderStatus::from($order->status);

        return $status === FoodOrderStatus::Delivered;
    }

    /**
     * Payload for the post-delivery rating UI (store, driver, items, existing review).
     *
     * @return array<string, mixed>
     */
    public function buildRatingForm(FoodOrder $order): array
    {
        $order->loadMissing(['store', 'items.menuItem', 'review.itemRatings', 'trip.driverDetail.user']);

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
            'items' => $order->items->map(fn (FoodOrderItem $line) => [
                'order_item_id' => (int) $line->id,
                'name' => $line->menuItem?->name,
                'image_url' => $line->menuItem?->image_url,
                'quantity' => (int) $line->quantity,
                'variations' => $line->variations,
            ])->values()->all(),
            'existing_review' => $review ? [
                'skipped' => (bool) $review->skipped,
                'store_rating' => $review->store_rating,
                'store_comment' => $review->store_comment,
                'submitted_at' => $review->submitted_at?->toIso8601String(),
                'items' => $review->itemRatings->map(fn (FoodOrderItemRating $itemRating) => [
                    'order_item_id' => (int) $itemRating->food_order_item_id,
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
    public function submit(FoodOrder $order, User $user, array $payload): FoodOrder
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
            $order = FoodOrder::query()->with(['items.menuItem', 'store'])->lockForUpdate()->findOrFail($order->id);

            if ($order->user_rated) {
                throw ValidationException::withMessages([
                    'order' => 'You have already submitted feedback for this order.',
                ]);
            }

            $review = FoodOrderReview::create([
                'food_order_id' => $order->id,
                'user_id' => $user->id,
                'food_store_id' => $order->food_store_id,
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

                FoodOrderItemRating::create([
                    'food_order_review_id' => $review->id,
                    'food_order_item_id' => $orderItem->id,
                    'food_menu_item_id' => $orderItem->food_menu_item_id,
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
                'status' => FoodOrderStatus::Rated,
            ]);

            $order = $order->fresh(['store', 'items.menuItem', 'review.itemRatings']);

            $this->notifications->notifyRatingReceived($order);

            return $order;
        });
    }

    /**
     * Mark the order as rated without scores (user skipped feedback).
     */
    public function skip(FoodOrder $order, User $user): FoodOrder
    {
        if (! $this->canRate($order, $user)) {
            throw ValidationException::withMessages([
                'order' => 'This order cannot be rated.',
            ]);
        }

        return DB::transaction(function () use ($order, $user) {
            $order = FoodOrder::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->user_rated) {
                throw ValidationException::withMessages([
                    'order' => 'You have already submitted feedback for this order.',
                ]);
            }

            FoodOrderReview::create([
                'food_order_id' => $order->id,
                'user_id' => $user->id,
                'food_store_id' => $order->food_store_id,
                'skipped' => true,
                'submitted_at' => now(),
            ]);

            $order->update([
                'user_rated' => true,
                'rated_at' => now(),
                'status' => FoodOrderStatus::Rated,
            ]);

            return $order->fresh(['store', 'items.menuItem', 'review.itemRatings']);
        });
    }

    /**
     * Write driver RequestRating and update driver aggregate rating.
     */
    public function rateDriver(FoodOrder $order, User $user, int $rating, ?string $comment): void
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
    public function aggregateStoreRating(FoodStore $store): void
    {
        $stats = FoodOrderReview::query()
            ->where('food_store_id', $store->id)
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
