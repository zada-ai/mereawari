<?php

namespace Modules\WhatsApp\Services;

use App\Models\Languages;
use App\Models\User;
use Illuminate\Support\Carbon;
use Modules\WhatsApp\Events\WhatsAppSessionEnded;
use Modules\WhatsApp\Events\WhatsAppSessionStarted;
use Modules\WhatsApp\Models\ConversationFlow;
use Modules\WhatsApp\Models\ConversationLog;
use Modules\WhatsApp\Models\ConversationStep;
use Modules\WhatsApp\Models\ConversationVariable;
use Modules\WhatsApp\Models\WhatsAppAccount;
use Modules\WhatsApp\Models\WhatsAppSession;

class WhatsAppSessionService
{
    public function resolveOrCreate(WhatsAppAccount $account, string $phone): WhatsAppSession
    {
        $normalized = $this->normalizePhone($phone);

        $session = WhatsAppSession::query()
            ->where('phone', $normalized)
            ->whereIn('status', ['open', 'idle', 'human_handoff'])
            ->latest('id')
            ->first();

        if ($session) {
            $session->update([
                'whatsapp_account_id' => $account->id,
                'status' => $session->status === 'idle' ? 'open' : $session->status,
                'last_message_at' => now(),
                'user_id' => $session->user_id ?: $this->findUserId($normalized),
            ]);

            return $session->fresh(['flow', 'step', 'variables']);
        }

        // Brand-new sessions start on the onboarding flow (choose language) if it exists and is
        // active; falls back to root directly so installs that haven't re-seeded still work.
        $entryFlow = ConversationFlow::query()
            ->where('code', 'onboarding')
            ->where('is_active', true)
            ->latest('version')
            ->first();

        if (! $entryFlow) {
            $entryFlow = ConversationFlow::query()
                ->where('code', 'root')
                ->where('is_active', true)
                ->latest('version')
                ->first();
        }

        $firstStep = $entryFlow
            ? ConversationStep::query()->where('flow_id', $entryFlow->id)->orderBy('sort')->first()
            : null;

        $inheritedLanguage = WhatsAppSession::query()
            ->where('phone', $normalized)
            ->whereNotNull('language')
            ->latest('id')
            ->value('language');

        $session = WhatsAppSession::query()->create([
            'whatsapp_account_id' => $account->id,
            'phone' => $normalized,
            'user_id' => $this->findUserId($normalized),
            // Inherit from a prior session when available so ride-management keywords
            // work immediately after booking without re-prompting for language.
            'language' => $inheritedLanguage,
            'status' => 'open',
            'current_flow_id' => $entryFlow?->id,
            'current_step_id' => $firstStep?->id,
            'started_at' => now(),
            'last_message_at' => now(),
            'meta' => [],
        ]);

        event(new WhatsAppSessionStarted($session));

        $this->log($session, 'session_started', ['phone' => $normalized]);

        return $session->fresh(['flow', 'step', 'variables']);
    }

    public function setFlow(WhatsAppSession $session, string $flowCode, ?string $stepKey = null): WhatsAppSession
    {
        $flow = ConversationFlow::query()
            ->where('code', $flowCode)
            ->where('is_active', true)
            ->latest('version')
            ->firstOrFail();

        $step = ConversationStep::query()
            ->where('flow_id', $flow->id)
            ->when($stepKey, fn ($q) => $q->where('key', $stepKey))
            ->orderBy('sort')
            ->firstOrFail();

        $session->update([
            'current_flow_id' => $flow->id,
            'current_step_id' => $step->id,
            'status' => 'open',
            'last_message_at' => now(),
        ]);

        $this->log($session, 'flow_switched', ['flow' => $flowCode, 'step' => $step->key]);

        return $session->fresh(['flow', 'step', 'variables']);
    }

    public function advanceToStep(WhatsAppSession $session, string $stepKey): WhatsAppSession
    {
        $step = ConversationStep::query()
            ->where('flow_id', $session->current_flow_id)
            ->where('key', $stepKey)
            ->firstOrFail();

        $session->update([
            'current_step_id' => $step->id,
            'last_message_at' => now(),
        ]);

        return $session->fresh(['flow', 'step', 'variables']);
    }

    /**
     * Validates against active app languages (falls back to the configured default if the
     * requested code isn't active/known) and persists it on the session.
     */
    public function setLanguage(WhatsAppSession $session, string $language): WhatsAppSession
    {
        $language = mb_strtolower(trim($language));
        $isActive = Languages::query()->where('code', $language)->where('active', true)->exists();

        if (! $isActive) {
            $language = (string) config('whatsapp.session.default_language', 'en');
        }

        $session->update(['language' => $language]);

        $this->log($session, 'language_changed', ['language' => $language]);

        return $session->fresh(['flow', 'step', 'variables']);
    }

    public function setVariable(WhatsAppSession $session, string $key, mixed $value, ?string $type = null): void
    {
        ConversationVariable::query()->updateOrCreate(
            ['session_id' => $session->id, 'key' => $key],
            [
                'value' => ['data' => $value],
                'type' => $type ?? gettype($value),
            ]
        );
    }

    public function getVariables(WhatsAppSession $session): array
    {
        $vars = [];
        foreach ($session->variables as $variable) {
            $vars[$variable->key] = data_get($variable->value, 'data');
        }

        return $vars;
    }

    public function startHandoff(WhatsAppSession $session, int $agentId): WhatsAppSession
    {
        $session->update([
            'status' => 'human_handoff',
            'handoff_agent_id' => $agentId,
            'handoff_started_at' => now(),
        ]);

        $this->log($session, 'handoff_started', ['agent_id' => $agentId]);

        return $session->fresh(['flow', 'step', 'variables']);
    }

    /**
     * Hands the conversation back to the bot. Deliberately leaves current_flow_id/current_step_id
     * untouched — the customer resumes exactly where they were, rather than being bounced back
     * to the root menu.
     */
    public function resumeBot(WhatsAppSession $session): WhatsAppSession
    {
        $session->update([
            'status' => 'open',
            'handoff_agent_id' => null,
            'handoff_started_at' => null,
        ]);

        $this->log($session, 'handoff_ended');

        return $session->fresh(['flow', 'step', 'variables']);
    }

    public function close(WhatsAppSession $session, string $reason = 'ended'): void
    {
        $session->update([
            'status' => 'closed',
            'ended_at' => now(),
        ]);

        event(new WhatsAppSessionEnded($session));
        $this->log($session, 'session_ended', ['reason' => $reason]);
    }

    public function markIdleIfStale(): int
    {
        $minutes = (int) config('whatsapp.session.idle_minutes', 30);
        $cutoff = Carbon::now()->subMinutes($minutes);

        return WhatsAppSession::query()
            ->where('status', 'open')
            ->where(function ($q) use ($cutoff) {
                $q->whereNull('last_message_at')->orWhere('last_message_at', '<', $cutoff);
            })
            ->update(['status' => 'idle']);
    }

    public function log(WhatsAppSession $session, string $event, array $context = [], string $level = 'info'): void
    {
        ConversationLog::query()->create([
            'session_id' => $session->id,
            'level' => $level,
            'event' => $event,
            'context' => $context,
        ]);
    }

    public function resolveRegisteredUserId(string $phone): ?int
    {
        return $this->findUserId($this->normalizePhone($phone));
    }

    protected function findUserId(string $phone): ?int
    {
        $digits = $this->normalizePhone($phone);
        if ($digits === '') {
            return null;
        }

        $candidates = array_values(array_unique(array_filter([
            $digits,
            '+'.$digits,
            ltrim($digits, '0'),
        ])));

        // Also match local mobile without country dial code (e.g. 923001234567 -> 3001234567, 03001234567)
        $countries = \App\Models\Country::query()
            ->whereNotNull('dial_code')
            ->get(['dial_code'])
            ->sortByDesc(fn ($c) => strlen(preg_replace('/\D+/', '', (string) $c->dial_code) ?? ''));

        foreach ($countries as $country) {
            $code = preg_replace('/\D+/', '', (string) $country->dial_code) ?? '';
            if ($code !== '' && str_starts_with($digits, $code)) {
                $local = substr($digits, strlen($code));
                if ($local !== '') {
                    $candidates[] = $local;
                    $candidates[] = '0'.ltrim($local, '0');
                }
                break;
            }
        }

        $candidates = array_values(array_unique(array_filter($candidates)));

        $user = User::query()
            ->belongsToRole('user')
            ->whereIn('mobile', $candidates)
            ->first();

        return $user?->id;
    }

    protected function normalizePhone(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? $phone;
    }
}
