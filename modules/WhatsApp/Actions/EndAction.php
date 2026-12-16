<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;

class EndAction implements ConversationActionInterface
{
    public function code(): string
    {
        return 'end';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $text = (string) data_get($step->action_config, 'text', $step->prompt ?? 'Goodbye!');

        return new ActionResult(
            ok: true,
            replies: $text !== '' ? [$text] : [],
            endSession: true,
        );
    }
}
