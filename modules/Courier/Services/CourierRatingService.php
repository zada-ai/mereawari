<?php

namespace Modules\Courier\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Models\CourierOrderRating;
use Modules\Courier\Support\CourierNotificationCopy;

/**
 * @group Courier-Service-Rating
 *
 * The customer rates the driver once per delivered job (or skips, so the app stops asking). The
 * driver's running average lives on their user record, the same place taxi and the other modules keep it.
 */
class CourierRatingService
{
    /** Quick reasons the app offers; the app translates them. */
    public const POSITIVE_TAGS = ['on_time', 'polite', 'careful_handling', 'good_communication'];

    public const NEGATIVE_TAGS = ['late', 'rude', 'careless_handling', 'poor_communication'];

    public static function tags(): array
    {
        return ['positive' => self::POSITIVE_TAGS, 'negative' => self::NEGATIVE_TAGS];
    }

    public function canRate(CourierOrder $order, ?User $user = null): bool
    {
        return ($user === null || (int) $order->user_id === (int) $user->id)
            && $order->user_id !== null
            && $order->status === CourierOrderStatus::Completed->value
            && $order->claimed_by_driver_id !== null
            && ! $order->user_rated;
    }

    /**
     * @param  list<string>  $tags
     *
     * @throws CourierException
     */
    public function rate(CourierOrder $order, User $user, int $rating, ?string $comment, array $tags = []): CourierOrderRating
    {
        if ($rating < 1 || $rating > 5) {
            throw new CourierException('invalid_rating', 'Choose between 1 and 5 stars.');
        }
        $tags = array_values(array_intersect(array_unique($tags), [...self::POSITIVE_TAGS, ...self::NEGATIVE_TAGS]));
        $comment = $comment !== null ? trim($comment) : null;

        return $this->record($order, $user, false, fn (CourierOrder $locked) => [
            'rating' => $rating,
            'comment' => $comment !== '' ? $comment : null,
            'tags' => $tags ?: null,
        ]);
    }

    public function skip(CourierOrder $order, User $user): CourierOrderRating
    {
        return $this->record($order, $user, true, fn () => []);
    }

    /** @param \Closure(CourierOrder): array<string, mixed> $fields */
    private function record(CourierOrder $order, User $user, bool $skipped, \Closure $fields): CourierOrderRating
    {
        return DB::transaction(function () use ($order, $user, $skipped, $fields) {
            $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $this->canRate($locked, $user)) {
                throw new CourierException('rating_not_allowed', 'This job cannot be rated.');
            }

            $row = CourierOrderRating::query()->create([
                'courier_order_id' => $locked->id,
                'user_id' => $user->id,
                'driver_id' => $locked->claimed_by_driver_id,
                'skipped' => $skipped,
            ] + $fields($locked));

            $locked->forceFill(['user_rated' => true])->save();
            $order->user_rated = true;

            if (! $skipped) {
                $this->updateDriverAverage($locked, (int) $row->rating);
                app(CourierCustomerNotificationService::class)->notify($locked, CourierNotificationCopy::RATING_THANKS);
            }

            return $row;
        });
    }

    private function updateDriverAverage(CourierOrder $order, int $rating): void
    {
        $this->addToDriverAverage($order->driver, $rating);
    }

    /** Fold one more rating into the driver's running average (also used for marketplace deliveries, which are not rated through a Courier job). */
    public function addToDriverAverage(?\App\Models\Admin\Driver $driver, int $rating): void
    {
        $driverUser = $driver?->user;
        if (! $driverUser) {
            return;
        }

        $total = (float) $driverUser->rating_total + $rating;
        $count = (int) $driverUser->no_of_ratings + 1;
        $driverUser->update([
            'rating_total' => $total,
            'no_of_ratings' => $count,
            'rating' => round($total / $count, 2),
        ]);
    }
}
