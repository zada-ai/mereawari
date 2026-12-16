<?php

namespace Modules\WhatsApp\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\Events\WhatsAppMessageReceived;
use Modules\WhatsApp\Models\WhatsAppAccount;
use Modules\WhatsApp\Models\WhatsAppMessage;
use Modules\WhatsApp\Services\ConversationEngine;
use Modules\WhatsApp\Services\WhatsAppMessageService;
use Modules\WhatsApp\Services\WhatsAppSessionService;
use Throwable;

class ProcessWhatsAppWebhookJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /**
     * Give a concurrent duplicate/retry a moment before it retries, so the
     * job holding the per-sender lock (see processIncoming()) below has time
     * to finish and commit.
     *
     * @var list<int>
     */
    public array $backoff = [2, 5, 10];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public int $accountId,
        public array $payload,
    ) {}

    public function handle(
        WhatsAppSessionService $sessions,
        ConversationEngine $engine,
        WhatsAppMessageService $messages,
    ): void {
        if ((int) get_settings(config('whatsapp.setting_key', 'whatsapp-addon')) !== 1) {
            Log::channel('whatsapp')->info('Webhook processing skipped — addon disabled');

            return;
        }

        $account = WhatsAppAccount::query()->find($this->accountId);
        if (! $account || ! $account->is_active) {
            Log::channel('whatsapp')->info('Webhook processing skipped — account inactive');

            return;
        }

        $entries = data_get($this->payload, 'entry', []);
        foreach ($entries as $entry) {
            foreach (data_get($entry, 'changes', []) as $change) {
                $value = data_get($change, 'value', []);

                foreach (data_get($value, 'statuses', []) as $status) {
                    $wamid = (string) data_get($status, 'id', '');
                    if ($wamid === '') {
                        continue;
                    }
                    WhatsAppMessage::query()
                        ->where('wamid', $wamid)
                        ->update(['status' => (string) data_get($status, 'status', 'sent')]);
                }

                foreach (data_get($value, 'messages', []) as $incoming) {
                    $this->processIncoming($account, $incoming, $sessions, $engine, $messages);
                }
            }
        }
    }

    /**
     * @param  array<string, mixed>  $incoming
     */
    protected function processIncoming(
        WhatsAppAccount $account,
        array $incoming,
        WhatsAppSessionService $sessions,
        ConversationEngine $engine,
        WhatsAppMessageService $messages,
    ): void {
        $wamid = (string) data_get($incoming, 'id', '');
        if ($wamid !== '' && WhatsAppMessage::query()->where('wamid', $wamid)->exists()) {
            Log::channel('whatsapp')->info('Duplicate wamid skipped', ['wamid' => $wamid]);

            return;
        }

        $from = (string) data_get($incoming, 'from', '');
        $type = (string) data_get($incoming, 'type', 'text');

        // Two webhook deliveries for the same sender arriving close together
        // (e.g. a button tap immediately followed by a typed reply) can land
        // on separate concurrent queue workers. Without this lock, the second
        // job can read the session's pre-advance step/variables — running the
        // wrong conversation step (or an action step with stale/empty
        // variables) instead of waiting for the first job's state change to
        // commit. Uses the 'file' cache store explicitly (flock-based),
        // regardless of the app's default CACHE_DRIVER, so this works across
        // separate PHP processes without requiring any extra setup.
        $lock = Cache::store('file')->lock('whatsapp-inbound-'.$from, 30);

        try {
            $lock->block(15);
        } catch (LockTimeoutException $e) {
            Log::channel('whatsapp')->warning('Timed out waiting for WhatsApp session lock — retrying job', [
                'from' => $from,
            ]);

            throw $e;
        }

        try {
            $session = $sessions->resolveOrCreate($account, $from);

            $message = WhatsAppMessage::query()->create([
                'session_id' => $session->id,
                'whatsapp_account_id' => $account->id,
                'direction' => 'inbound',
                'type' => $type,
                'wamid' => $wamid !== '' ? $wamid : null,
                'from_phone' => $from,
                'to_phone' => $account->display_phone_number,
                'payload' => $incoming,
                'status' => 'received',
            ]);

            event(new WhatsAppMessageReceived($message));

            if ($wamid !== '') {
                $messages->markRead($account, $wamid);
            }

            $inbound = $this->normalizeInbound($incoming);
            $sessions->log($session, 'message_received', [
                'type' => $type,
                'preview' => mb_substr((string) data_get($inbound, 'text', ''), 0, 120),
            ]);

            if ($session->status === 'human_handoff') {
                $sessions->log($session, 'handoff_message_received', [
                    'preview' => mb_substr((string) data_get($inbound, 'text', ''), 0, 120),
                ]);

                return;
            }

            $engine->handle($account, $session, $inbound);
        } finally {
            $lock->release();
        }
    }

    /**
     * @param  array<string, mixed>  $incoming
     * @return array<string, mixed>
     */
    protected function normalizeInbound(array $incoming): array
    {
        $type = (string) data_get($incoming, 'type', 'text');

        $text = match ($type) {
            'text' => (string) data_get($incoming, 'text.body', ''),
            'button' => (string) data_get($incoming, 'button.text', data_get($incoming, 'button.payload', '')),
            'interactive' => (string) (
                data_get($incoming, 'interactive.button_reply.title')
                ?? data_get($incoming, 'interactive.list_reply.title')
                ?? ''
            ),
            default => '',
        };

        $buttonId = (string) (
            data_get($incoming, 'interactive.button_reply.id')
            ?? data_get($incoming, 'interactive.list_reply.id')
            ?? data_get($incoming, 'button.payload')
            ?? ''
        );

        $location = null;
        if ($type === 'location') {
            $location = [
                'latitude' => data_get($incoming, 'location.latitude'),
                'longitude' => data_get($incoming, 'location.longitude'),
                'name' => data_get($incoming, 'location.name'),
                'address' => data_get($incoming, 'location.address'),
            ];
        }

        return [
            'text' => $text,
            'button_id' => $buttonId,
            'location' => $location,
            'raw_type' => $type,
        ];
    }

    public function failed(?Throwable $e): void
    {
        Log::channel('whatsapp')->error('ProcessWhatsAppWebhookJob failed', [
            'account_id' => $this->accountId,
            'error' => $e?->getMessage(),
        ]);
    }
}
