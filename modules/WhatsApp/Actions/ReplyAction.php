<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;

class ReplyAction implements ConversationActionInterface
{
    public function code(): string
    {
        return 'reply';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $text = (string) data_get($step->action_config, 'text', $step->prompt ?? '');

        return ActionResult::ok($step->next_step_key, $text !== '' ? [$text] : []);
    }
}
