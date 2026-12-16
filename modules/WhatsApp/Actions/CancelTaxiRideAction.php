<?php

namespace Modules\WhatsApp\Actions;

use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppTaxiBookingService;
use RuntimeException;
use Throwable;

class CancelTaxiRideAction implements ConversationActionInterface
{
    public function __construct(
        protected WhatsAppTaxiBookingService $booking
    ) {}

    public function code(): string
    {
        return 'cancel_taxi_ride';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        try {
            $user = $this->booking->resolveOrCreateUser($session->phone);
            $session->update(['user_id' => $user->id]);

            $requestId = $variables['request_id'] ?? data_get($session->meta, 'active_request_id');
            $ride = $requestId
                ? $this->booking->findRideForUser($user->id, (string) $requestId)
                : null;
            $ride ??= $this->booking->activeRideForUser($user->id);

            if (! $ride) {
                return ActionResult::ok($step->next_step_key, ['No active ride to cancel.']);
            }

            $this->booking->cancelRide($user, $ride, 'Cancelled via WhatsApp');

            $meta = $session->meta ?? [];
            unset($meta['active_request_id']);
            $session->update(['meta' => $meta]);

            return ActionResult::ok($step->next_step_key, [
                "Ride {$ride->request_number} has been cancelled.",
            ], [
                'request_id' => null,
            ]);
        } catch (Throwable $e) {
            Log::channel('whatsapp')->error('CancelTaxiRideAction failed', [
                'session_id' => $session->id,
                'variables' => $variables,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            $userMessage = $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Sorry, something went wrong while cancelling your ride.';

            return ActionResult::fail($e->getMessage(), [$userMessage]);
        }
    }
}
