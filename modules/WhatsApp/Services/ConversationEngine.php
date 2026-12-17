<?php

namespace Modules\WhatsApp\Services;

use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\Actions\ActionRegistry;
use Modules\WhatsApp\Jobs\SendWhatsAppMessageJob;
use Modules\WhatsApp\Models\ConversationFlow;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\WhatsAppAccount;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\Intent\KeywordIntentDetector;

class ConversationEngine
{
    public function __construct(
        protected WhatsAppSessionService $sessions,
        protected ActionRegistry $actions = new ActionRegistry,
        protected KeywordIntentDetector $intentDetector = new KeywordIntentDetector,
    ) {}

    /**
     * @param  array<string, mixed>  $inbound
     */
    public function handle(WhatsAppAccount $account, WhatsAppSession $session, array $inbound): void
    {
        $session->loadMissing(['step.translations', 'flow', 'variables']);

        $text = mb_strtolower(trim((string) data_get($inbound, 'text', '')));
        $triggerKeywords = ['book ride', 'taxi booking', 'book a ride', 'book taxi', 'ride booking'];
        $isTriggerKeyword = in_array($text, $triggerKeywords, true);
        $botActive = (bool) data_get($session->meta, 'bot_triggered', false);
        $hasActiveRide = filled(data_get($session->meta, 'active_request_id'));
        $isRideMgmtKeyword = in_array($text, ['status', 'track', 'my ride', 'ride status', 'cancel', 'cancel ride', 'cancel trip'], true);

        // Allow user inside an active bot session to leave booking and talk to human support
        // on the same WhatsApp number.
        $exitKeywords = ['support', 'help', 'agent', 'human', 'exit', 'leave', 'stop', 'talk to support', 'customer support'];
        if ($botActive && in_array($text, $exitKeywords, true)) {
            $meta = is_array($session->meta) ? $session->meta : [];
            $meta['bot_triggered'] = false;
            $session->update([
                'status' => 'human_handoff',
                'meta' => $meta,
            ]);
            $this->sessions->log($session, 'human_handoff_requested', ['text' => $text]);

            $appName = trim((string) (function_exists('get_settings') ? get_settings('app_name') : '')) ?: config('app.name', 'MereSwari');
            $this->queueReply(
                $account,
                $session,
                "You have exited the ride booking bot. Our {$appName} support team will assist you here shortly. (Type \"Book Ride\" anytime to start booking again.)"
            );

            return;
        }

        // Stay completely silent for normal WhatsApp chat unless the user explicitly triggers
        // the bot ("book ride" / "taxi booking"), is already inside an active bot session,
        // or is managing an active ride.
        if (! $botActive && ! $isTriggerKeyword && ! ($hasActiveRide && $isRideMgmtKeyword)) {
            Log::channel('whatsapp')->info('Ignored non-trigger WhatsApp message', [
                'session_id' => $session->id,
                'phone' => $session->phone,
            ]);

            return;
        }

        // Require an existing registered app user before allowing WhatsApp ride booking.
        $registeredUserId = $session->user_id ?: $this->sessions->resolveRegisteredUserId($session->phone);
        if (! $registeredUserId) {
            Log::channel('whatsapp')->info('Rejected unregistered WhatsApp user', [
                'session_id' => $session->id,
                'phone' => $session->phone,
            ]);

            $appName = trim((string) (function_exists('get_settings') ? get_settings('app_name') : '')) ?: config('app.name', 'MereSwari');
            $androidUrl = trim((string) (function_exists('get_settings') ? get_settings('android_user') : ''));
            $iosUrl = trim((string) (function_exists('get_settings') ? get_settings('ios_user') : ''));

            $links = [];
            if (str_starts_with($androidUrl, 'http')) {
                $links[] = "Android App: {$androidUrl}";
            }
            if (str_starts_with($iosUrl, 'http')) {
                $links[] = "iOS App: {$iosUrl}";
            }
            if ($links === []) {
                $links[] = 'Register here: '.rtrim((string) config('app.url'), '/');
            }

            $this->queueReply(
                $account,
                $session,
                "Welcome to {$appName}!\n\n"
                ."Your WhatsApp number is not registered yet. Please download and register on the {$appName} app first, then message us again on WhatsApp to book your ride:\n\n"
                .implode("\n", $links)
            );

            return;
        }

        $sessionUpdates = [];
        if (! $session->user_id) {
            $sessionUpdates['user_id'] = $registeredUserId;
        }
        if ($isTriggerKeyword && ! $botActive) {
            $meta = is_array($session->meta) ? $session->meta : [];
            $meta['bot_triggered'] = true;
            $sessionUpdates['meta'] = $meta;
            $botActive = true;
        }
        if ($sessionUpdates !== []) {
            $session->update($sessionUpdates);
        }

        $variables = $this->sessions->getVariables($session);

        // Global keyword shortcuts. Suppressed while onboarding (choosing a language) is in
        // progress, otherwise a first trigger message would immediately bounce to root and skip
        // language selection entirely.
        $isOnboarding = $session->flow?->code === 'onboarding';

        // Pre-existing sessions (e.g. from before the onboarding flow existed, or an idle
        // session returning for a new conversation) haven't picked a language yet. Route them
        // through onboarding the next time they restart, instead of only doing this for
        // brand-new sessions.
        $needsLanguage = blank($session->language)
            && ConversationFlow::query()->where('code', 'onboarding')->where('is_active', true)->exists();

        if (! $isOnboarding && ($isTriggerKeyword || in_array($text, ['menu', 'start'], true))) {
            $session = $this->sessions->setFlow($session, $needsLanguage ? 'onboarding' : 'root');
        } elseif (in_array($text, ['language', 'lang', 'change language'], true)) {
            if (ConversationFlow::query()->where('code', 'onboarding')->where('is_active', true)->exists()) {
                $session = $this->sessions->setFlow($session, 'onboarding');
                $this->continueFromCurrentStep($account, $session, $inbound, autoAdvanceMessages: true);

                return;
            }
        } elseif (in_array($text, ['status', 'track', 'my ride', 'ride status'], true)) {
            if ($this->actions->has('ride_status')) {
                $this->runNamedAction($account, $session, 'ride_status', $inbound);

                return;
            }
        } elseif (in_array($text, ['cancel', 'cancel ride', 'cancel trip'], true)) {
            if ($this->actions->has('cancel_taxi_ride')) {
                $this->runNamedAction($account, $session, 'cancel_taxi_ride', $inbound);

                return;
            }
        } elseif (! $isOnboarding && $intent = $this->intentDetector->detect($text)) {
            if (! $session->flow || $session->flow->code === 'root') {
                if ($needsLanguage) {
                    // Pick a language first; the user can re-send their request afterwards.
                    $session = $this->sessions->setFlow($session, 'onboarding');
                    $this->continueFromCurrentStep($account, $session, $inbound, autoAdvanceMessages: true);

                    return;
                }

                $session = $this->sessions->setFlow($session, $intent);
                $this->sessions->setVariable($session, 'intent', $intent);
                $this->continueFromCurrentStep($account, $session, $inbound, autoAdvanceMessages: true);

                return;
            }
        }

        $step = $session->step;
        if (! $step) {
            $session = $this->sessions->setFlow($session, 'root');
            $step = $session->step;
        }

        if (! $step) {
            Log::channel('whatsapp')->warning('No conversation step for session', ['session_id' => $session->id]);

            return;
        }

        // Support numbered text replies (e.g. "1", "2") and option titles for non-interactive
        // gateways like Pingzaar where interactive lists/buttons are rendered as numbered text.
        $inbound = $this->resolveNumberedReply($session, $step, $inbound, $variables);

        // Ask / validate steps consume inbound before advancing.
        if (in_array($step->type, ['ask', 'validate'], true)) {
            // Soften validation: accept button replies as text for ask steps.
            $effectiveInbound = $inbound;
            if (! filled(data_get($effectiveInbound, 'text')) && filled(data_get($effectiveInbound, 'button_id'))) {
                $effectiveInbound['text'] = (string) data_get($effectiveInbound, 'button_id');
            }

            if (! $this->validateInbound($step, $effectiveInbound)) {
                $errorPrompt = $this->resolveStepContent($step, $session)['error'];
                $this->queueReply($account, $session, $this->render($errorPrompt, $variables));
                // Re-prompt current ask step UI (buttons / location request).
                $this->emitCurrentStep($account, $session);

                return;
            }

            $varKey = (string) data_get($step->validation_rules, 'variable', $step->key);
            // Note: button_id/text are always non-null strings (defaulted to ''), so a plain
            // `??` chain would incorrectly prefer an empty button_id over real typed text.
            // Pick the first *non-blank* candidate instead, in priority order.
            $value = data_get($effectiveInbound, 'text');
            foreach (['location', 'button_id', 'text'] as $candidateKey) {
                $candidate = data_get($effectiveInbound, $candidateKey);
                if (filled($candidate)) {
                    $value = $candidate;
                    break;
                }
            }
            $this->sessions->setVariable($session, $varKey, $value);
            $variables[$varKey] = $value;

            if ($step->next_step_key) {
                $session = $this->sessions->advanceToStep($session, $step->next_step_key);
                $this->continueFromCurrentStep($account, $session, $inbound);

                return;
            }
        }

        if ($step->type === 'action' && $step->action_code && $this->actions->has($step->action_code)) {
            $this->runActionStep($account, $session, $step, $inbound, $variables);

            return;
        }

        if (in_array($step->type, ['message', 'end'], true)) {
            $this->emitCurrentStep($account, $session);

            if ($step->type === 'end' || $step->action_code === 'end') {
                $this->sessions->close($session);
            } elseif ($step->next_step_key) {
                $session = $this->sessions->advanceToStep($session, $step->next_step_key);
                $this->continueFromCurrentStep($account, $session, $inbound, autoAdvanceMessages: true);
            }

            return;
        }

        // Branch on button id
        if ($step->type === 'branch') {
            $buttonId = (string) data_get($inbound, 'button_id', data_get($inbound, 'text', ''));
            $target = data_get($step->branches, $buttonId) ?? $step->next_step_key;
            if ($target) {
                if (in_array($target, ['taxi', 'delivery', 'root'], true) && ! ConversationStep::query()->where('flow_id', $session->current_flow_id)->where('key', $target)->exists()) {
                    $session = $this->sessions->setFlow($session, $target);
                } else {
                    $session = $this->sessions->advanceToStep($session, (string) $target);
                }
                $this->emitCurrentStep($account, $session);
            }
        }
    }

    /**
     * Runs whatever step the session is currently sitting on, without any inbound message —
     * used when something outside the normal webhook flow (e.g. WhatsAppRideNotifier switching
     * a session into the `rating` flow after a completed ride) needs to emit the first prompt
     * of a freshly-switched flow immediately.
     */
    public function resumeCurrentStep(WhatsAppAccount $account, WhatsAppSession $session): void
    {
        $meta = is_array($session->meta) ? $session->meta : [];
        if (empty($meta['bot_triggered'])) {
            $meta['bot_triggered'] = true;
            $session->update(['meta' => $meta]);
        }

        $this->continueFromCurrentStep($account, $session, [], autoAdvanceMessages: true);
    }

    /**
     * After advancing, either run an action immediately, emit prompts, or wait.
     *
     * @param  array<string, mixed>  $inbound
     */
    protected function continueFromCurrentStep(
        WhatsAppAccount $account,
        WhatsAppSession $session,
        array $inbound,
        bool $autoAdvanceMessages = false,
    ): void {
        $session->loadMissing(['step.translations', 'variables']);
        $step = $session->step;
        if (! $step) {
            return;
        }

        if ($step->type === 'action') {
            $variables = $this->sessions->getVariables($session);
            $this->runActionStep($account, $session, $step, $inbound, $variables);

            return;
        }

        if (in_array($step->type, ['message', 'ask', 'end'], true)) {
            $this->emitCurrentStep($account, $session);

            if ($step->type === 'end' || $step->action_code === 'end') {
                $this->sessions->close($session);

                return;
            }

            if ($autoAdvanceMessages && $step->type === 'message' && $step->next_step_key) {
                $session = $this->sessions->advanceToStep($session, $step->next_step_key);
                $this->continueFromCurrentStep($account, $session, $inbound, autoAdvanceMessages: true);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $inbound
     * @param  array<string, mixed>  $variables
     */
    protected function runActionStep(
        WhatsAppAccount $account,
        WhatsAppSession $session,
        ConversationStep $step,
        array $inbound,
        array $variables,
    ): void {
        $result = $this->actions->get((string) $step->action_code)->handle($session, $step, $inbound, $variables);

        foreach ($result->variables as $key => $value) {
            $this->sessions->setVariable($session, (string) $key, $value);
            $variables[$key] = $value;
        }

        foreach ($result->replies as $reply) {
            $this->queueReply($account, $session, $this->render($reply, $variables));
        }

        if ($result->interactive) {
            $this->queueInteractive($account, $session, $result->interactive);
        }

        if (! $result->ok) {
            return;
        }

        if ($result->switchFlow) {
            $session = $this->sessions->setFlow($session, $result->switchFlow);
            $this->continueFromCurrentStep($account, $session, $inbound, autoAdvanceMessages: true);

            return;
        }

        if ($result->endSession) {
            $this->sessions->close($session);

            return;
        }

        if ($result->nextStepKey) {
            $session = $this->sessions->advanceToStep($session, $result->nextStepKey);
            $this->continueFromCurrentStep($account, $session, $inbound);
        }
    }

    /**
     * Run a named action outside the current step (keyword shortcuts).
     *
     * @param  array<string, mixed>  $inbound
     */
    protected function runNamedAction(
        WhatsAppAccount $account,
        WhatsAppSession $session,
        string $code,
        array $inbound,
    ): void {
        $session->loadMissing(['variables']);
        $variables = $this->sessions->getVariables($session);
        $stub = new ConversationStep([
            'action_code' => $code,
            'next_step_key' => null,
            'action_config' => [],
        ]);
        $result = $this->actions->get($code)->handle($session, $stub, $inbound, $variables);

        foreach ($result->variables as $key => $value) {
            $this->sessions->setVariable($session, (string) $key, $value);
            $variables[$key] = $value;
        }

        foreach ($result->replies as $reply) {
            $this->queueReply($account, $session, $this->render($reply, $variables));
        }
    }

    /**
     * @param  array<string, mixed>  $interactive
     */
    protected function queueInteractive(WhatsAppAccount $account, WhatsAppSession $session, array $interactive): void
    {
        $kind = (string) ($interactive['kind'] ?? '');
        if ($kind === 'list') {
            $sections = (array) ($interactive['sections'] ?? []);
            $options = [];
            foreach ($sections as $section) {
                foreach ((array) ($section['rows'] ?? []) as $row) {
                    $id = (string) ($row['id'] ?? '');
                    $title = (string) ($row['title'] ?? '');
                    if ($id !== '' || $title !== '') {
                        $options[] = ['id' => $id, 'title' => $title];
                    }
                }
            }
            $this->sessions->setVariable($session, '_last_options', $options);

            SendWhatsAppMessageJob::dispatch($account->id, $session->id, 'list', [
                'body' => (string) ($interactive['body'] ?? 'Choose an option'),
                'button' => (string) ($interactive['button'] ?? 'Options'),
                'sections' => $sections,
            ]);

            return;
        }

        if ($kind === 'buttons') {
            $buttons = (array) ($interactive['buttons'] ?? []);
            $options = [];
            foreach ($buttons as $btn) {
                $id = (string) ($btn['id'] ?? '');
                $title = (string) ($btn['title'] ?? '');
                if ($id !== '' || $title !== '') {
                    $options[] = ['id' => $id, 'title' => $title];
                }
            }
            $this->sessions->setVariable($session, '_last_options', $options);

            SendWhatsAppMessageJob::dispatch($account->id, $session->id, 'buttons', [
                'body' => (string) ($interactive['body'] ?? ''),
                'buttons' => $buttons,
            ]);
        }
    }

    /**
     * Map numbered text replies ("1", "2") or option titles back to interactive button/list IDs.
     *
     * @param  array<string, mixed>  $inbound
     * @param  array<string, mixed>  $variables
     * @return array<string, mixed>
     */
    protected function resolveNumberedReply(
        WhatsAppSession $session,
        ConversationStep $step,
        array $inbound,
        array $variables,
    ): array {
        if (filled(data_get($inbound, 'button_id')) || ! filled(data_get($inbound, 'text'))) {
            return $inbound;
        }

        $validationType = (string) data_get($step->validation_rules, 'type', 'text');
        $acceptsChoice = $step->type === 'branch'
            || $step->type === 'action'
            || (in_array($step->type, ['ask', 'validate'], true) && $validationType === 'button');

        if (! $acceptsChoice) {
            return $inbound;
        }

        $options = $variables['_last_options'] ?? [];
        if (! is_array($options) || $options === []) {
            return $inbound;
        }

        $trimmed = trim((string) data_get($inbound, 'text', ''));
        if ($trimmed === '') {
            return $inbound;
        }

        // 1. Numeric choice ("1", "2", ...)
        if (ctype_digit($trimmed)) {
            $idx = ((int) $trimmed) - 1;
            if (isset($options[$idx]) && filled($options[$idx]['id'] ?? null)) {
                $inbound['button_id'] = (string) $options[$idx]['id'];

                return $inbound;
            }
        }

        // 2. Exact title or ID match (case-insensitive)
        $lower = mb_strtolower($trimmed);
        foreach ($options as $opt) {
            $optId = (string) ($opt['id'] ?? '');
            $optTitle = (string) ($opt['title'] ?? '');
            if ($optId !== '' && ($lower === mb_strtolower($optId) || $lower === mb_strtolower($optTitle))) {
                $inbound['button_id'] = $optId;

                return $inbound;
            }
        }

        return $inbound;
    }

    public function emitCurrentStep(WhatsAppAccount $account, WhatsAppSession $session): void
    {
        $session->loadMissing(['step.translations', 'variables']);
        $step = $session->step;
        if (! $step) {
            return;
        }

        $variables = $this->sessions->getVariables($session);
        $content = $this->resolveStepContent($step, $session);
        $prompt = $this->render($content['prompt'], $variables);

        if ($prompt === '') {
            return;
        }

        $buttons = $content['buttons'];
        if (is_array($buttons) && $buttons !== []) {
            $options = [];
            foreach ($buttons as $btn) {
                $id = (string) ($btn['id'] ?? '');
                $title = (string) ($btn['title'] ?? '');
                if ($id !== '' || $title !== '') {
                    $options[] = ['id' => $id, 'title' => $title];
                }
            }
            $this->sessions->setVariable($session, '_last_options', $options);

            SendWhatsAppMessageJob::dispatch($account->id, $session->id, 'buttons', [
                'body' => $prompt,
                'buttons' => $buttons,
            ]);

            return;
        }

        if (data_get($step->action_config, 'location_request')) {
            SendWhatsAppMessageJob::dispatch($account->id, $session->id, 'location_request', [
                'body' => $prompt,
            ]);

            return;
        }

        $this->queueReply($account, $session, $prompt);
    }

    /**
     * @param  array<string, mixed>  $inbound
     */
    protected function validateInbound(ConversationStep $step, array $inbound): bool
    {
        $rules = $step->validation_rules ?? [];
        $type = (string) data_get($rules, 'type', 'text');

        return match ($type) {
            'location' => filled(data_get($inbound, 'location.latitude')) && filled(data_get($inbound, 'location.longitude')),
            'location_or_text' => (
                (filled(data_get($inbound, 'location.latitude')) && filled(data_get($inbound, 'location.longitude')))
                || filled(data_get($inbound, 'text'))
            ),
            'button' => filled(data_get($inbound, 'button_id')) || filled(data_get($inbound, 'text')),
            'text' => filled(data_get($inbound, 'text')),
            default => true,
        };
    }

    /**
     * Resolve the effective (localized) prompt/error/buttons for a step, given the session's
     * language. The step's own `prompt` / `validation_rules.error` / `action_config.buttons`
     * are the base/default-language content; a matching `ConversationStepTranslation` row
     * (if any) overrides individual fields, falling back to the base content field-by-field
     * so partial translations are fine.
     *
     * @return array{prompt: string, error: string, buttons: array<int, array<string, mixed>>|null}
     */
    protected function resolveStepContent(ConversationStep $step, WhatsAppSession $session): array
    {
        $language = (string) ($session->language ?: 'en');
        $translation = $step->relationLoaded('translations')
            ? $step->translationFor($language)
            : null;

        $baseButtons = data_get($step->action_config, 'buttons');
        $baseButtons = is_array($baseButtons) ? $baseButtons : null;

        return [
            'prompt' => filled($translation?->prompt) ? $translation->prompt : (string) ($step->prompt ?? ''),
            'error' => filled($translation?->error_message)
                ? $translation->error_message
                : (string) data_get($step->validation_rules, 'error', 'Invalid input. Please try again.'),
            'buttons' => $this->mergeButtonTranslations($baseButtons, $translation?->buttons),
        ];
    }

    /**
     * Overlay translated button titles (matched by id) onto the base/default-language buttons,
     * preserving the base list's ids/order as the source of truth.
     *
     * @param  array<int, array<string, mixed>>|null  $baseButtons
     * @param  array<int, array<string, mixed>>|null  $translatedButtons
     * @return array<int, array<string, mixed>>|null
     */
    protected function mergeButtonTranslations(?array $baseButtons, ?array $translatedButtons): ?array
    {
        if (! $baseButtons || ! $translatedButtons) {
            return $baseButtons;
        }

        $titleOverridesById = [];
        foreach ($translatedButtons as $override) {
            $id = (string) data_get($override, 'id', '');
            $title = data_get($override, 'title');
            if ($id !== '' && filled($title)) {
                $titleOverridesById[$id] = (string) $title;
            }
        }

        if ($titleOverridesById === []) {
            return $baseButtons;
        }

        return array_map(
            fn (array $button) => isset($titleOverridesById[(string) ($button['id'] ?? '')])
                ? array_merge($button, ['title' => $titleOverridesById[(string) $button['id']]])
                : $button,
            $baseButtons
        );
    }

    /**
     * @param  array<string, mixed>  $variables
     */
    protected function render(string $template, array $variables): string
    {
        return preg_replace_callback('/\{\{\s*([a-zA-Z0-9_]+)\s*\}\}/', function ($matches) use ($variables) {
            $value = $variables[$matches[1]] ?? '';
            if (is_array($value)) {
                return json_encode($value);
            }

            return (string) $value;
        }, $template) ?? $template;
    }

    protected function queueReply(WhatsAppAccount $account, WhatsAppSession $session, string $body): void
    {
        if (trim($body) === '') {
            return;
        }

        SendWhatsAppMessageJob::dispatch($account->id, $session->id, 'text', [
            'body' => $body,
        ]);

        $this->sessions->log($session, 'reply_queued', ['preview' => mb_substr($body, 0, 120)]);
    }
}
