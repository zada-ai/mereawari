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

    /**
     * Receive inbound Pingzaar WhatsApp webhook events and normalize into Meta payload format.
     */
    public function handlePingzaar(Request $request): Response
    {
        // DEBUG: log every raw hit so we can see if Pingzaar reaches us and in what shape.
        Log::channel('whatsapp')->info('Pingzaar webhook RAW HIT', [
            'method' => $request->method(),
            'keys' => array_keys($request->all()),
            'raw' => mb_substr((string) json_encode($request->all()), 0, 1500),
        ]);

        $addonRaw = get_settings(config('whatsapp.setting_key', 'whatsapp-addon'));
        $addonEnabled = (int) $addonRaw === 1;

        if (! $addonEnabled) {
            Log::channel('whatsapp')->warning('Pingzaar webhook accepted but addon disabled');

            return response('EVENT_RECEIVED', 200);
        }

        $account = $this->accounts->active();

        if (! $account || ! $account->is_active) {
            Log::channel('whatsapp')->warning('Pingzaar webhook accepted but account inactive');

            return response('EVENT_RECEIVED', 200);
        }

        $expectedSecret = trim((string) data_get($account->meta, 'pingzaar_webhook_secret', ''));
        if ($expectedSecret !== '') {
            $provided = (string) (
                $request->query('secret')
                ?: $request->header('X-Pingzaar-Secret')
                ?: $request->input('secret', '')
            );
            if ($provided === '' || ! hash_equals($expectedSecret, $provided)) {
                Log::channel('whatsapp')->warning('Pingzaar webhook secret mismatch');

                return response('Forbidden', 403);
            }
        }

        $payload = $request->all();

        // Ignore outbound / echo events if flagged
        if (
            filter_var(data_get($payload, 'fromMe', data_get($payload, 'data.fromMe', false)), FILTER_VALIDATE_BOOLEAN)
            || filter_var(data_get($payload, 'from_me', data_get($payload, 'data.from_me', false)), FILTER_VALIDATE_BOOLEAN)
            || strtolower((string) data_get($payload, 'direction', data_get($payload, 'data.direction', ''))) === 'outbound'
        ) {
            return response('EVENT_RECEIVED', 200);
        }

        $rawFrom = (string) (
            data_get($payload, 'data.phone')
            ?? data_get($payload, 'data.from')
            ?? data_get($payload, 'data.sender')
            ?? data_get($payload, 'data.wid')
            ?? data_get($payload, 'phone')
            ?? data_get($payload, 'from')
            ?? data_get($payload, 'sender')
            ?? data_get($payload, 'wa_id')
            ?? ''
        );

        // Strip WhatsApp JID suffix (@s.whatsapp.net / @c.us) and non-digits
        $rawFrom = preg_replace('/@.*$/', '', $rawFrom) ?? $rawFrom;
        $from = preg_replace('/\D+/', '', $rawFrom) ?? '';

        if ($from === '') {
            Log::channel('whatsapp')->info('Pingzaar webhook ignored (no sender phone)', ['keys' => array_keys($payload)]);

            return response('EVENT_RECEIVED', 200);
        }

        $senderName = (string) (
            data_get($payload, 'data.name')
            ?? data_get($payload, 'data.pushName')
            ?? data_get($payload, 'name')
            ?? data_get($payload, 'pushName')
            ?? data_get($payload, 'sender_name')
            ?? $from
        );

        $msgId = (string) (
            data_get($payload, 'data.id')
            ?? data_get($payload, 'id')
            ?? data_get($payload, 'message_id')
            ?? data_get($payload, 'uid')
            ?? ('pz_in_'.uniqid())
        );

        $lat = data_get($payload, 'data.latitude')
            ?? data_get($payload, 'latitude')
            ?? data_get($payload, 'lat')
            ?? data_get($payload, 'location.latitude')
            ?? data_get($payload, 'data.location.latitude');
        $lng = data_get($payload, 'data.longitude')
            ?? data_get($payload, 'longitude')
            ?? data_get($payload, 'lng')
            ?? data_get($payload, 'lon')
            ?? data_get($payload, 'location.longitude')
            ?? data_get($payload, 'data.location.longitude');

        $text = (string) (
            data_get($payload, 'data.message')
            ?? data_get($payload, 'data.text')
            ?? data_get($payload, 'data.body')
            ?? data_get($payload, 'message')
            ?? data_get($payload, 'text')
            ?? data_get($payload, 'body')
            ?? data_get($payload, 'content')
            ?? ''
        );

        if (is_numeric($lat) && is_numeric($lng)) {
            $msgObj = [
                'from' => $from,
                'id' => $msgId,
                'timestamp' => (string) time(),
                'type' => 'location',
                'location' => [
                    'latitude' => (float) $lat,
                    'longitude' => (float) $lng,
                    'name' => (string) (data_get($payload, 'location.name', data_get($payload, 'data.location.name', ''))),
                    'address' => (string) (data_get($payload, 'location.address', data_get($payload, 'data.location.address', $text))),
                ],
            ];
        } else {
            if (trim($text) === '') {
                Log::channel('whatsapp')->info('Pingzaar webhook ignored (empty message)', ['from' => $from]);

                return response('EVENT_RECEIVED', 200);
            }

            $msgObj = [
                'from' => $from,
                'id' => $msgId,
                'timestamp' => (string) time(),
                'type' => 'text',
                'text' => ['body' => $text],
            ];
        }

        $normalized = [
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => $account->business_account_id ?: 'pingzaar',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => [
                            'display_phone_number' => $account->display_phone_number,
                            'phone_number_id' => $account->phone_number_id ?: 'pingzaar',
                        ],
                        'contacts' => [[
                            'profile' => ['name' => $senderName],
                            'wa_id' => $from,
                        ]],
                        'messages' => [$msgObj],
                    ],
                ]],
            ]],
        ];

        ProcessWhatsAppWebhookJob::dispatch($account->id, $normalized);

        Log::channel('whatsapp')->info('Pingzaar webhook queued for processing', [
            'account_id' => $account->id,
            'from' => $from,
            'type' => $msgObj['type'],
        ]);

        return response('EVENT_RECEIVED', 200);
    }
}
