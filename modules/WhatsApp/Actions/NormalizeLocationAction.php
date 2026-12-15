<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppTaxiBookingService;

class NormalizeLocationAction implements ConversationActionInterface
{
    public function __construct(
        protected WhatsAppTaxiBookingService $booking
    ) {}

    public function code(): string
    {
        return 'normalize_location';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $sourceKey = (string) data_get($step->action_config, 'source', 'pickup');
        $prefix = (string) data_get($step->action_config, 'prefix', $sourceKey);
        $raw = $variables[$sourceKey] ?? null;

        $place = $this->booking->resolvePlace($raw);
        if (! $place) {
            $retry = (string) data_get($step->action_config, 'retry_step', $sourceKey === 'drop' ? 'ask_drop' : 'ask_pickup');

            return new ActionResult(
                ok: true,
                nextStepKey: $retry,
                replies: [
                    (string) data_get($step->action_config, 'error', 'I could not understand that location. Please send a location pin or a clearer address.'),
                ],
            );
        }

        if ($prefix === 'pickup') {
            $zone = find_zone($place['lat'], $place['lng']);
            if (! $zone) {
                return new ActionResult(
                    ok: true,
                    nextStepKey: (string) data_get($step->action_config, 'retry_step', 'ask_pickup'),
                    replies: ['Sorry, we do not serve that pickup location yet. Please share another pickup point.'],
                );
            }
        }

        return ActionResult::ok($step->next_step_key, [
            "Got it — {$prefix}: {$place['address']}",
        ], [
            "{$prefix}_lat" => $place['lat'],
            "{$prefix}_lng" => $place['lng'],
            "{$prefix}_address" => $place['address'],
        ]);
    }
}
