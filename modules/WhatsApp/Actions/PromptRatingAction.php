<?php

namespace Modules\WhatsApp\Actions;

use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;

class PromptRatingAction implements ConversationActionInterface
{
    public function code(): string
    {
        return 'prompt_rating';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $driverName = $variables['driver_name'] ?? null;
        $body = $driverName
            ? "How was your ride with {$driverName}? Please rate 1-5."
            : 'How was your ride? Please rate 1-5.';

        $rows = [
            ['id' => 'rating_1', 'title' => '⭐ 1 — Poor'],
            ['id' => 'rating_2', 'title' => '⭐⭐ 2 — Fair'],
            ['id' => 'rating_3', 'title' => '⭐⭐⭐ 3 — Good'],
            ['id' => 'rating_4', 'title' => '⭐⭐⭐⭐ 4 — Very good'],
            ['id' => 'rating_5', 'title' => '⭐⭐⭐⭐⭐ 5 — Excellent'],
        ];

        return ActionResult::ok(
            $step->next_step_key ?: 'select_rating',
            [],
            [],
            [
                'kind' => 'list',
                'body' => $body,
                'button' => 'Rate',
                'sections' => [
                    [
                        'title' => 'Rating',
                        'rows' => $rows,
                    ],
                ],
            ]
        );
    }
}
