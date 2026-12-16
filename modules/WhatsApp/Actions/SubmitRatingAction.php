<?php

namespace Modules\WhatsApp\Actions;

use App\Models\Request\RequestRating;
use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppTaxiBookingService;
use Throwable;

/**
 * Records a WhatsApp customer's driver rating. Reuses the same `request_ratings` table and
 * aggregate-update logic as RatingsController::rateRequest(), but without any auth() dependency
 * — this runs inside a queued job, same constraint already documented for booking pricing.
 */
class SubmitRatingAction implements ConversationActionInterface
{
    public function __construct(
        protected WhatsAppTaxiBookingService $booking,
    ) {}

    public function code(): string
    {
        return 'submit_rating';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $choice = (string) ($variables['rating_choice'] ?? '');
        $stars = $this->parseStars($choice);

        if ($stars === null) {
            return ActionResult::ok(
                (string) data_get($step->action_config, 'retry_step', 'ask_rating'),
                ['Please pick a rating between 1 and 5.'],
            );
        }

        $userId = $session->user_id ?: ($variables['user_id'] ?? null);
        $requestId = $variables['request_id'] ?? data_get($session->meta, 'active_request_id');

        $ride = ($userId && $requestId)
            ? $this->booking->findRideForUser((int) $userId, (string) $requestId)
            : null;

        if (! $ride || $ride->user_rated || ! $ride->driver_id) {
            return new ActionResult(
                ok: true,
                endSession: true,
                replies: ['Thanks for the feedback!'],
            );
        }

        try {
            $driver = $ride->driverDetail;
            $driverUser = $driver?->user;

            RequestRating::create([
                'request_id' => $ride->id,
                'user_id' => $ride->user_id,
                'driver_id' => $ride->driver_id,
                'rating' => $stars,
                'comment' => null,
                'user_rating' => true,
                'driver_rating' => false,
            ]);

            if ($driverUser) {
                $ratingTotal = $driverUser->rating_total + $stars;
                $noOfRatings = $driverUser->no_of_ratings + 1;

                $driverUser->update([
                    'rating' => round($ratingTotal / $noOfRatings, 2),
                    'rating_total' => $ratingTotal,
                    'no_of_ratings' => $noOfRatings,
                ]);
            }

            $ride->update(['user_rated' => true]);

            $driverName = $driverUser->name ?? $driver?->name ?? 'your driver';
            $starsDisplay = str_repeat('⭐', $stars);

            return new ActionResult(
                ok: true,
                endSession: true,
                replies: ["Thanks for rating {$driverName} {$starsDisplay}!"],
            );
        } catch (Throwable $e) {
            Log::channel('whatsapp')->error('SubmitRatingAction failed', [
                'session_id' => $session->id,
                'request_id' => $ride->id,
                'message' => $e->getMessage(),
            ]);

            return new ActionResult(
                ok: true,
                endSession: true,
                replies: ['Sorry, we could not save your rating. Thanks anyway!'],
            );
        }
    }

    protected function parseStars(string $choice): ?int
    {
        if (preg_match('/^rating_([1-5])$/', $choice, $m)) {
            return (int) $m[1];
        }

        if (preg_match('/^[1-5]$/', trim($choice))) {
            return (int) trim($choice);
        }

        return null;
    }
}
