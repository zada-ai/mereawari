<?php

namespace Modules\WhatsApp\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\Jobs\ProcessWhatsAppWebhookJob;
use Modules\WhatsApp\Models\WhatsAppAccount;
use Modules\WhatsApp\Repositories\WhatsAppAccountRepository;

class WebhookController extends Controller
{
    public function __construct(
        protected WhatsAppAccountRepository $accounts
    ) {}

    /**
     * Meta webhook verification challenge.
     */
    public function verify(Request $request): Response
    {
        $mode = (string) $request->query('hub_mode', $request->query('hub.mode', ''));
        $token = (string) $request->query('hub_verify_token', $request->query('hub.verify_token', ''));
        $challenge = (string) $request->query('hub_challenge', $request->query('hub.challenge', ''));

        $account = $this->accounts->active() ?? WhatsAppAccount::query()->latest('id')->first();

        if ($mode === 'subscribe' && $account && hash_equals((string) $account->verify_token, $token)) {
            Log::channel('whatsapp')->info('Webhook verified');

            return response($challenge, 200)->header('Content-Type', 'text/plain');
        }

        Log::channel('whatsapp')->warning('Webhook verification failed');

        return response('Forbidden', 403);
    }

    /**
     * Receive inbound webhook events. Signature verified by middleware.
     */
    public function handle(Request $request): Response
    {
        $addonRaw = get_settings(config('whatsapp.setting_key', 'whatsapp-addon'));
        $addonEnabled = (int) $addonRaw === 1;

        Log::channel('whatsapp')->info('Webhook POST received', [
            'addon_raw' => $addonRaw,
            'addon_enabled' => $addonEnabled,
            'has_entry' => is_array(data_get($request->all(), 'entry')),
            'message_count' => count(data_get($request->all(), 'entry.0.changes.0.value.messages', []) ?: []),
        ]);

        if (! $addonEnabled) {
            Log::channel('whatsapp')->warning('Webhook accepted but addon disabled — not processing');

            return response('EVENT_RECEIVED', 200);
        }

        /** @var WhatsAppAccount|null $account */
        $account = $request->attributes->get('whatsapp_account') ?? $this->accounts->active();

        if (! $account || ! $account->is_active) {
            Log::channel('whatsapp')->warning('Webhook accepted but account inactive — not processing');

            return response('EVENT_RECEIVED', 200);
        }

        ProcessWhatsAppWebhookJob::dispatch($account->id, $request->all());

        Log::channel('whatsapp')->info('Webhook queued for processing', [
            'account_id' => $account->id,
            'queue' => config('queue.default'),
        ]);

        return response('EVENT_RECEIVED', 200);
    }
}
