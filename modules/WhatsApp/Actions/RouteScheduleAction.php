<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;

class RouteScheduleAction implements ConversationActionInterface
{
    public function code(): string
    {
        return 'route_schedule';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $choice = mb_strtolower(trim((string) ($variables['schedule_choice'] ?? '')));

        if (in_array($choice, ['later', 'schedule', 'schedule later'], true)) {
            return ActionResult::ok('ask_schedule_datetime');
        }

        if (in_array($choice, ['now', 'ride now'], true)) {
            $summary = trim((string) ($variables['confirm_summary'] ?? ''));

            return ActionResult::ok('ask_confirm', [], [
                'is_later' => false,
                'confirm_summary' => $summary."\nWhen: Now",
            ]);
        }

        // Unrecognized reply — the menu only ever offers Now/Later, so this
        // means a garbled/typed reply. Re-show the question rather than fail silently.
        return ActionResult::ok('ask_schedule', [
            'Please choose Ride Now or Schedule for Later.',
        ]);
    }
}
