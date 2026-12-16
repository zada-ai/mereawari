<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppTaxiBookingService;

class RideStatusAction implements ConversationActionInterface
{
    public function __construct(
        protected WhatsAppTaxiBookingService $booking
    ) {}

    public function code(): string
    {
        return 'ride_status';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $userId = $session->user_id ?: ($variables['user_id'] ?? null);
        if (! $userId) {
            $user = $this->booking->resolveOrCreateUser($session->phone);
            $userId = $user->id;
            $session->update(['user_id' => $userId]);
        }

        $requestId = $variables['request_id'] ?? data_get($session->meta, 'active_request_id');
        $ride = $requestId
            ? $this->booking->findRideForUser((int) $userId, (string) $requestId)
            : null;
        $ride ??= $this->booking->activeRideForUser((int) $userId);

        if (! $ride) {
            return ActionResult::ok($step->next_step_key, [
                'You have no active ride. Reply taxi or delivery to book one.',
            ]);
        }

        return ActionResult::ok($step->next_step_key, [
            $this->booking->formatRideStatus($ride),
        ], [
            'request_id' => $ride->id,
            'request_number' => $ride->request_number,
        ]);
    }
}
