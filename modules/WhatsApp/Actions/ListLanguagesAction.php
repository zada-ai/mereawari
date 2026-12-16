<?php

namespace Modules\WhatsApp\Actions;

use App\Models\Languages;
use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;

class ListLanguagesAction implements ConversationActionInterface
{
    public function code(): string
    {
        return 'list_languages';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $languages = Languages::query()
            ->where('active', true)
            ->orderByDesc('default_status')
            ->orderBy('name')
            ->get(['code', 'name']);

        $skipToStep = (string) data_get($step->action_config, 'skip_to', 'apply_language');

        if ($languages->isEmpty()) {
            // No languages configured — skip straight to applying the default and move on.
            return ActionResult::ok(
                $skipToStep,
                [],
                ['language_choice' => config('whatsapp.session.default_language', 'en')]
            );
        }

        // Only one language available — nothing to choose, skip the menu.
        if ($languages->count() === 1) {
            return ActionResult::ok(
                $skipToStep,
                [],
                ['language_choice' => $languages->first()->code]
            );
        }

        $rows = $languages->map(fn ($language) => [
            'id' => $language->code,
            'title' => $language->name,
        ])->all();

        return ActionResult::ok(
            $step->next_step_key ?: 'select_language',
            [],
            [],
            [
                'kind' => 'list',
                'body' => 'Please choose your language.',
                'button' => 'Language',
                'sections' => [
                    [
                        'title' => 'Languages',
                        'rows' => $rows,
                    ],
                ],
            ]
        );
    }
}
