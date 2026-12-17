<?php

namespace Modules\WhatsApp\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\WhatsApp\Events\WhatsAppMessageSent;
use Modules\WhatsApp\Models\WhatsAppAccount;
use Modules\WhatsApp\Models\WhatsAppMessage;
use Modules\WhatsApp\Models\WhatsAppSession;
use Throwable;

class WhatsAppMessageService
{
    public function sendText(WhatsAppAccount $account, string $to, string $body, ?WhatsAppSession $session = null, bool $isAgent = false, ?int $agentId = null): WhatsAppMessage
    {
        return $this->send($account, $to, 'text', [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $this->normalizePhone($to),
            'type' => 'text',
            'text' => ['preview_url' => false, 'body' => $body],
        ], $session, $isAgent, $agentId);
    }

    public function sendTemplate(WhatsAppAccount $account, string $to, string $name, string $language, array $components = [], ?WhatsAppSession $session = null): WhatsAppMessage
    {
        $payload = [
            'messaging_product' => 'whatsapp',
            'to' => $this->normalizePhone($to),
            'type' => 'template',
            'template' => [
                'name' => $name,
                'language' => ['code' => $language],
            ],
        ];

        if ($components !== []) {
            $payload['template']['components'] = $components;
        }

        return $this->send($account, $to, 'template', $payload, $session);
    }

    public function sendButtons(WhatsAppAccount $account, string $to, string $body, array $buttons, ?WhatsAppSession $session = null): WhatsAppMessage
    {
        $actionButtons = [];
        foreach (array_slice($buttons, 0, 3) as $index => $button) {
            $actionButtons[] = [
                'type' => 'reply',
                'reply' => [
                    'id' => (string) ($button['id'] ?? 'btn_'.$index),
                    'title' => mb_substr((string) ($button['title'] ?? 'Option'), 0, 20),
                ],
            ];
        }

        return $this->send($account, $to, 'interactive', [
            'messaging_product' => 'whatsapp',
            'to' => $this->normalizePhone($to),
            'type' => 'interactive',
            'interactive' => [
                'type' => 'button',
                'body' => ['text' => $body],
                'action' => ['buttons' => $actionButtons],
            ],
        ], $session);
    }

    public function sendInteractiveList(WhatsAppAccount $account, string $to, string $body, string $buttonText, array $sections, ?WhatsAppSession $session = null): WhatsAppMessage
    {
        return $this->send($account, $to, 'interactive', [
            'messaging_product' => 'whatsapp',
            'to' => $this->normalizePhone($to),
            'type' => 'interactive',
            'interactive' => [
                'type' => 'list',
                'body' => ['text' => $body],
                'action' => [
                    'button' => mb_substr($buttonText, 0, 20),
                    'sections' => $sections,
                ],
            ],
        ], $session);
    }

    public function sendLocationRequest(WhatsAppAccount $account, string $to, string $body, ?WhatsAppSession $session = null): WhatsAppMessage
    {
        return $this->send($account, $to, 'interactive', [
            'messaging_product' => 'whatsapp',
            'to' => $this->normalizePhone($to),
            'type' => 'interactive',
            'interactive' => [
                'type' => 'location_request_message',
                'body' => ['text' => $body],
                'action' => ['name' => 'send_location'],
            ],
        ], $session);
    }

    public function sendImage(WhatsAppAccount $account, string $to, string $link, ?string $caption = null, ?WhatsAppSession $session = null): WhatsAppMessage
    {
        $image = ['link' => $link];
        if ($caption) {
            $image['caption'] = $caption;
        }

        return $this->send($account, $to, 'image', [
            'messaging_product' => 'whatsapp',
            'to' => $this->normalizePhone($to),
            'type' => 'image',
            'image' => $image,
        ], $session);
    }

    public function markRead(WhatsAppAccount $account, string $wamid): void
    {
        $provider = (string) data_get($account->meta, 'provider', 'meta');

        if ($provider === 'pingzaar' || blank($account->access_token) || blank($account->phone_number_id)) {
            return;
        }

        try {
            $this->client($account)->post($account->phone_number_id.'/messages', [
                'messaging_product' => 'whatsapp',
                'status' => 'read',
                'message_id' => $wamid,
            ]);
        } catch (Throwable $e) {
            Log::channel('whatsapp')->warning('markRead failed', ['error' => $e->getMessage()]);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function send(WhatsAppAccount $account, string $to, string $type, array $payload, ?WhatsAppSession $session = null, bool $isAgent = false, ?int $agentId = null): WhatsAppMessage
    {
        $message = WhatsAppMessage::query()->create([
            'session_id' => $session?->id,
            'whatsapp_account_id' => $account->id,
            'direction' => 'outbound',
            'type' => $type,
            'to_phone' => $this->normalizePhone($to),
            'from_phone' => $account->display_phone_number,
            'payload' => $payload,
            'status' => 'queued',
            'is_agent' => $isAgent,
            'agent_id' => $agentId,
        ]);

        $provider = (string) data_get($account->meta, 'provider', 'meta');

        if ($provider === 'pingzaar') {
            return $this->sendViaPingzaar($account, $message, $type, $payload);
        }

        if ($provider === 'both' && (blank($account->access_token) || blank($account->phone_number_id))) {
            return $this->sendViaPingzaar($account, $message, $type, $payload);
        }

        try {
            $response = $this->client($account)->post($account->phone_number_id.'/messages', $payload);
            $json = $response->json() ?? [];

            if (! $response->successful()) {
                if ($provider === 'both') {
                    Log::channel('whatsapp')->warning('Meta Graph API failed; falling back to Pingzaar', [
                        'status' => $response->status(),
                        'message_id' => $message->id,
                    ]);

                    return $this->sendViaPingzaar($account, $message, $type, $payload);
                }

                $message->update([
                    'status' => 'failed',
                    'error' => json_encode($json),
                    'payload' => array_merge($payload, ['provider' => 'meta', 'response' => $this->safeResponse($json)]),
                ]);

                Log::channel('whatsapp')->error('Graph API send failed', [
                    'status' => $response->status(),
                    'message_id' => $message->id,
                ]);

                return $message->fresh();
            }

            $wamid = data_get($json, 'messages.0.id');

            $message->update([
                'status' => 'sent',
                'wamid' => $wamid,
                'payload' => array_merge($payload, ['provider' => 'meta', 'response' => $this->safeResponse($json)]),
            ]);

            event(new WhatsAppMessageSent($message->fresh()));

            Log::channel('whatsapp')->info('Outbound message sent via Meta', [
                'message_id' => $message->id,
                'type' => $type,
                'to' => $message->to_phone,
            ]);
        } catch (Throwable $e) {
            if ($provider === 'both') {
                Log::channel('whatsapp')->warning('Meta Graph API exception; falling back to Pingzaar', [
                    'message_id' => $message->id,
                    'error' => $e->getMessage(),
                ]);

                return $this->sendViaPingzaar($account, $message, $type, $payload);
            }

            $message->update([
                'status' => 'failed',
                'error' => $e->getMessage(),
            ]);

            Log::channel('whatsapp')->error('Graph API exception', [
                'message_id' => $message->id,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }

        return $message->fresh();
    }

    /**
     * Send outbound WhatsApp message through Pingzaar WhatsApp API.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function sendViaPingzaar(WhatsAppAccount $account, WhatsAppMessage $message, string $type, array $payload): WhatsAppMessage
    {
        $meta = is_array($account->meta) ? $account->meta : [];
        $secret = trim((string) ($meta['pingzaar_secret'] ?? ''));
        $pzAccount = trim((string) ($meta['pingzaar_account'] ?? ''));
        $baseUrl = trim((string) ($meta['pingzaar_base_url'] ?? '')) ?: 'https://wa.pingzaar.com/api/send/whatsapp';

        // Fallback to Third-Party SMS settings if Pingzaar WhatsApp keys are already saved there
        if ($secret === '' && function_exists('get_sms_settings')) {
            $secret = trim((string) get_sms_settings('pingzaar_wa_secret'));
        }
        if ($pzAccount === '' && function_exists('get_sms_settings')) {
            $pzAccount = trim((string) get_sms_settings('pingzaar_wa_account'));
        }

        if ($secret === '' || $pzAccount === '') {
            $message->update([
                'status' => 'failed',
                'error' => 'Pingzaar WhatsApp API secret or account ID is not configured.',
                'payload' => array_merge($payload, ['provider' => 'pingzaar']),
            ]);

            Log::channel('whatsapp')->error('Pingzaar credentials missing', ['message_id' => $message->id]);

            return $message->fresh();
        }

        $recipient = '+'.ltrim($this->normalizePhone((string) $message->to_phone), '+');

        $form = [
            'secret' => $secret,
            'account' => $pzAccount,
            'recipient' => $recipient,
        ];

        if ($type === 'image' && filled(data_get($payload, 'image.link'))) {
            $form['type'] = 'media';
            $form['media_url'] = (string) data_get($payload, 'image.link');
            $form['media_type'] = 'image';
            $form['message'] = (string) data_get($payload, 'image.caption', '');
        } else {
            $form['type'] = 'text';
            $form['message'] = $this->formatPingzaarText($type, $payload);
        }

        try {
            $response = Http::timeout(20)->asForm()->post($baseUrl, $form);
            $json = $response->json() ?? [];
            $ok = $response->successful() && (
                (int) ($json['status'] ?? 0) === 200
                || ($json['success'] ?? false) === true
                || strtolower((string) ($json['status'] ?? '')) === 'success'
            );

            if (! $ok) {
                $message->update([
                    'status' => 'failed',
                    'error' => json_encode($json ?: ['http_status' => $response->status(), 'body' => mb_substr($response->body(), 0, 500)]),
                    'payload' => array_merge($payload, ['provider' => 'pingzaar', 'response' => $this->safeResponse($json)]),
                ]);

                Log::channel('whatsapp')->error('Pingzaar send failed', [
                    'status' => $response->status(),
                    'message_id' => $message->id,
                    'response' => $json,
                ]);

                return $message->fresh();
            }

            $wamid = (string) (data_get($json, 'data.id') ?? data_get($json, 'message_id') ?? ('pz_'.uniqid()));

            $message->update([
                'status' => 'sent',
                'wamid' => $wamid,
                'payload' => array_merge($payload, ['provider' => 'pingzaar', 'response' => $this->safeResponse($json)]),
            ]);

            event(new WhatsAppMessageSent($message->fresh()));

            Log::channel('whatsapp')->info('Outbound message sent via Pingzaar', [
                'message_id' => $message->id,
                'type' => $type,
                'to' => $recipient,
            ]);
        } catch (Throwable $e) {
            $message->update([
                'status' => 'failed',
                'error' => $e->getMessage(),
                'payload' => array_merge($payload, ['provider' => 'pingzaar']),
            ]);

            Log::channel('whatsapp')->error('Pingzaar API exception', [
                'message_id' => $message->id,
                'error' => $e->getMessage(),
            ]);
        }

        return $message->fresh();
    }

    /**
     * Convert Meta-style payloads (text / interactive buttons / lists / templates) to clean text for Pingzaar.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function formatPingzaarText(string $type, array $payload): string
    {
        if ($type === 'text') {
            return (string) data_get($payload, 'text.body', '');
        }

        if ($type === 'interactive') {
            $interactiveType = (string) data_get($payload, 'interactive.type', '');
            $body = (string) data_get($payload, 'interactive.body.text', '');

            if ($interactiveType === 'button') {
                $lines = [];
                foreach ((array) data_get($payload, 'interactive.action.buttons', []) as $i => $btn) {
                    $title = (string) data_get($btn, 'reply.title', '');
                    if ($title !== '') {
                        $lines[] = ($i + 1).'. '.$title;
                    }
                }

                return $lines !== [] ? trim($body)."\n\n".implode("\n", $lines) : $body;
            }

            if ($interactiveType === 'list') {
                $lines = [];
                $n = 1;
                foreach ((array) data_get($payload, 'interactive.action.sections', []) as $section) {
                    $secTitle = (string) data_get($section, 'title', '');
                    if ($secTitle !== '') {
                        $lines[] = "*{$secTitle}*";
                    }
                    foreach ((array) data_get($section, 'rows', []) as $row) {
                        $title = (string) data_get($row, 'title', '');
                        $desc = (string) data_get($row, 'description', '');
                        if ($title !== '') {
                            $lines[] = $n.'. '.$title.($desc !== '' ? " — {$desc}" : '');
                            $n++;
                        }
                    }
                }

                return $lines !== [] ? trim($body)."\n\n".implode("\n", $lines) : $body;
            }

            if ($interactiveType === 'location_request_message') {
                return trim($body)."\n\n(Please share your WhatsApp location pin or type your address.)";
            }

            return $body;
        }

        if ($type === 'template') {
            $name = (string) data_get($payload, 'template.name', 'Notification');
            $params = [];
            foreach ((array) data_get($payload, 'template.components', []) as $component) {
                foreach ((array) data_get($component, 'parameters', []) as $param) {
                    $val = data_get($param, 'text');
                    if (is_string($val) && $val !== '') {
                        $params[] = $val;
                    }
                }
            }

            return $params !== [] ? implode("\n", $params) : $name;
        }

        return (string) (data_get($payload, 'text.body') ?? data_get($payload, 'interactive.body.text') ?? '');
    }

    protected function client(WhatsAppAccount $account)
    {
        $base = rtrim((string) config('whatsapp.graph_api_base'), '/');
        $version = trim((string) config('whatsapp.graph_api_version'), '/');

        return Http::baseUrl("{$base}/{$version}/")
            ->withToken((string) $account->access_token)
            ->acceptJson()
            ->asJson()
            ->timeout(30);
    }

    protected function normalizePhone(string $phone): string
    {
        return preg_replace('/\D+/', '', $phone) ?? $phone;
    }

    /**
     * @param  array<string, mixed>  $json
     * @return array<string, mixed>
     */
    protected function safeResponse(array $json): array
    {
        unset($json['access_token']);

        return $json;
    }
}
