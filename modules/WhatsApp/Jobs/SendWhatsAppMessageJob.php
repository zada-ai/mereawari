<?php

namespace Modules\WhatsApp\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\Models\WhatsAppAccount;
use Modules\WhatsApp\Models\WhatsAppSession;
use Modules\WhatsApp\Services\WhatsAppMessageService;
use Throwable;

class SendWhatsAppMessageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $backoff = 30;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public int $accountId,
        public ?int $sessionId,
        public string $kind,
        public array $data,
    ) {}

    public function handle(WhatsAppMessageService $messages): void
    {
        if ((int) get_settings(config('whatsapp.setting_key', 'whatsapp-addon')) !== 1) {
            Log::channel('whatsapp')->info('Outbound skipped — addon disabled', [
                'account_id' => $this->accountId,
            ]);

            return;
        }

        $account = WhatsAppAccount::query()->find($this->accountId);
        if (! $account || ! $account->is_active) {
            Log::channel('whatsapp')->warning('Outbound skipped — account inactive', [
                'account_id' => $this->accountId,
            ]);

            return;
        }

        $session = $this->sessionId
            ? WhatsAppSession::query()->find($this->sessionId)
            : null;

        $to = $session?->phone ?? (string) ($this->data['to'] ?? '');
        if ($to === '') {
            return;
        }

        match ($this->kind) {
            'text' => $messages->sendText(
                $account,
                $to,
                (string) ($this->data['body'] ?? ''),
                $session,
                (bool) ($this->data['is_agent'] ?? false),
                isset($this->data['agent_id']) ? (int) $this->data['agent_id'] : null,
            ),
            'template' => $messages->sendTemplate(
                $account,
                $to,
                (string) ($this->data['name'] ?? ''),
                (string) ($this->data['language'] ?? 'en'),
                (array) ($this->data['components'] ?? []),
                $session
            ),
            'buttons' => $messages->sendButtons(
                $account,
                $to,
                (string) ($this->data['body'] ?? ''),
                (array) ($this->data['buttons'] ?? []),
                $session
            ),
            'list' => $messages->sendInteractiveList(
                $account,
                $to,
                (string) ($this->data['body'] ?? ''),
                (string) ($this->data['button'] ?? 'Choose'),
                (array) ($this->data['sections'] ?? []),
                $session
            ),
            'location_request' => $messages->sendLocationRequest(
                $account,
                $to,
                (string) ($this->data['body'] ?? ''),
                $session
            ),
            'image' => $messages->sendImage(
                $account,
                $to,
                (string) ($this->data['link'] ?? ''),
                $this->data['caption'] ?? null,
                $session
            ),
            default => Log::channel('whatsapp')->warning('Unknown outbound kind', ['kind' => $this->kind]),
        };
    }

    public function failed(?Throwable $e): void
    {
        Log::channel('whatsapp')->error('SendWhatsAppMessageJob failed', [
            'account_id' => $this->accountId,
            'session_id' => $this->sessionId,
            'kind' => $this->kind,
            'error' => $e?->getMessage(),
        ]);
    }
}
