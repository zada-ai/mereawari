<?php

namespace Modules\Ecommerce\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Enums\EcommerceSubOrderStatus as Status;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceDeliveryRating;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-DeliveryRating
 *
 * "Rate your delivery experience": the customer rates the courier who brought one package, once, within a week of it
 * arriving. The courier's running average is updated the same way Courier job ratings do it. Rating the goods is a
 * review (separate, per product).
 */
class EcommerceDeliveryRatingService
{
    /** Days after delivery during which the courier can still be rated. */
    public const WINDOW_DAYS = 7;

    public const POSITIVE_TAGS = ['on_time', 'polite', 'careful_handling', 'good_communication'];

    public const NEGATIVE_TAGS = ['late', 'rude', 'careless_handling', 'poor_communication'];

    public function canRate(EcommerceSubOrder $sub): bool
    {
        return $sub->status === Status::Delivered
            && $sub->delivered_at !== null
            && now()->lessThanOrEqualTo($sub->delivered_at->copy()->addDays(self::WINDOW_DAYS))
            && ! EcommerceDeliveryRating::query()->where('ecommerce_sub_order_id', $sub->id)->exists();
    }

    /**
     * @param  list<string>  $tags
     *
     * @throws EcommerceOrderException
     */
    public function rate(User $user, int $subOrderId, int $rating, ?string $comment, array $tags = []): EcommerceDeliveryRating
    {
        if ($rating < 1 || $rating > 5) {
            throw new EcommerceOrderException('invalid_rating', 'Choose between 1 and 5 stars.', 422);
        }
        $tags = array_values(array_intersect(array_unique($tags), [...self::POSITIVE_TAGS, ...self::NEGATIVE_TAGS]));
        $comment = $comment !== null ? trim($comment) : null;

        return DB::transaction(function () use ($user, $subOrderId, $rating, $comment, $tags) {
            $sub = EcommerceSubOrder::query()->whereKey($subOrderId)->lockForUpdate()->first();
            if (! $sub || (int) $sub->order()->value('user_id') !== (int) $user->id) {
                throw new EcommerceOrderException('not_found', 'Order not found.', 404);
            }
            if ($sub->status !== Status::Delivered) {
                throw new EcommerceOrderException('not_delivered', 'You can rate the delivery once the package has arrived.', 409);
            }
            if (EcommerceDeliveryRating::query()->where('ecommerce_sub_order_id', $sub->id)->exists()) {
                throw new EcommerceOrderException('already_rated', 'You have already rated this delivery.', 409);
            }
            if (! $this->canRate($sub)) {
                throw new EcommerceOrderException('rating_closed', 'The time to rate this delivery has passed.', 409);
            }

            $driverId = $this->driverId($sub);
            $row = EcommerceDeliveryRating::query()->create([
                'ecommerce_sub_order_id' => $sub->id, 'user_id' => $user->id, 'driver_id' => $driverId,
                'rating' => $rating, 'comment' => $comment !== '' ? $comment : null, 'tags' => $tags ?: null,
            ]);

            if ($driverId && class_exists(\Modules\Courier\Services\CourierRatingService::class)) {
                app(\Modules\Courier\Services\CourierRatingService::class)->addToDriverAverage(\App\Models\Admin\Driver::query()->find($driverId), $rating);
            }

            return $row;
        });
    }

    /** The courier who delivered the package, from its courier job. */
    private function driverId(EcommerceSubOrder $sub): ?int
    {
        if (! $sub->courier_order_id || ! class_exists(\Modules\Courier\Models\CourierOrder::class)) {
            return null;
        }

        return \Modules\Courier\Models\CourierOrder::query()->whereKey($sub->courier_order_id)->value('claimed_by_driver_id');
    }

    /** @return array{rating: int, comment: ?string, tags: list<string>}|null */
    public function forPresenter(EcommerceSubOrder $sub): ?array
    {
        $row = EcommerceDeliveryRating::query()->where('ecommerce_sub_order_id', $sub->id)->first();

        return $row ? ['rating' => $row->rating, 'comment' => $row->comment, 'tags' => $row->tags ?? []] : null;
    }
}
