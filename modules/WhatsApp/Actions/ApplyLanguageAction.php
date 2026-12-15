<?php

namespace Modules\WhatsApp\Actions;

use App\Models\Languages;
use Modules\WhatsApp\DTOs\ActionResult;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppSessionService;

class ApplyLanguageAction implements ConversationActionInterface
{
    public function __construct(
        protected WhatsAppSessionService $sessions
    ) {}

    public function code(): string
    {
        return 'apply_language';
    }

    public function handle(WhatsAppSession $session, ConversationStep $step, array $inbound, array $variables): ActionResult
    {
        $choice = (string) ($variables['language_choice'] ?? config('whatsapp.session.default_language', 'en'));

        $this->sessions->setLanguage($session, $choice);

        $languageName = Languages::query()->where('code', mb_strtolower(trim($choice)))->value('name');

        return new ActionResult(
            ok: true,
            switchFlow: 'root',
            replies: [
                $languageName ? "Language set to {$languageName}." : 'Language updated.',
            ],
        );
    }
}
