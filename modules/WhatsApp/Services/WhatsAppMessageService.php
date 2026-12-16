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

        try {
            $response = $this->client($account)->post($account->phone_number_id.'/messages', $payload);
            $json = $response->json() ?? [];

            if (! $response->successful()) {
                $message->update([
                    'status' => 'failed',
                    'error' => json_encode($json),
                    'payload' => array_merge($payload, ['response' => $this->safeResponse($json)]),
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
                'payload' => array_merge($payload, ['response' => $this->safeResponse($json)]),
            ]);

            event(new WhatsAppMessageSent($message->fresh()));

            Log::channel('whatsapp')->info('Outbound message sent', [
                'message_id' => $message->id,
                'type' => $type,
                'to' => $message->to_phone,
            ]);
        } catch (Throwable $e) {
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
