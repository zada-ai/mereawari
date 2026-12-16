<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\Intent\IntentDetectorInterface;

class DetectIntentAction implements ConversationActionInterface
{
    public function __construct(
        protected IntentDetectorInterface $detector
    ) {}

    public function code(): string
    {
        return 'detect_intent';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $text = (string) data_get($inbound, 'text', '');
        $buttonId = (string) data_get($inbound, 'button_id', '');
        $source = $buttonId !== '' ? $buttonId : $text;

        $intent = in_array($source, ['taxi', 'delivery', 'parcel'], true)
            ? ($source === 'parcel' ? 'delivery' : $source)
            : $this->detector->detect($source);

        if (! $intent) {
            $fallback = (string) data_get($step->action_config, 'fallback_step', $step->key);

            return ActionResult::ok($fallback, [
                (string) data_get($step->action_config, 'fallback_message', 'Please reply with taxi or delivery.'),
            ]);
        }

        return new ActionResult(
            ok: true,
            switchFlow: $intent,
            variables: ['intent' => $intent],
        );
    }
}
