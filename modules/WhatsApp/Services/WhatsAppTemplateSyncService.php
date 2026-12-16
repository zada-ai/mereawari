<?php

namespace Modules\WhatsApp\Services;

use Illuminate\Support\Facades\Http;
use Modules\WhatsApp\Models\WhatsAppAccount;
use Modules\WhatsApp\Models\WhatsAppTemplate;
use RuntimeException;

/**
 * Pulls the WABA's real message templates (name, language, category, approval status, body)
 * from the Graph API into the local `whatsapp_templates` table, so "approved" here reflects
 * Meta's actual state instead of whatever an admin last typed into the status dropdown.
 *
 * `event_key` is admin-set metadata (which ride-lifecycle event a template services) — sync
 * never touches it, since Meta has no concept of it.
 */
class WhatsAppTemplateSyncService
{
    public function syncFromMeta(WhatsAppAccount $account): int
    {
        if (blank($account->business_account_id)) {
            throw new RuntimeException('Business Account ID is not set on this WhatsApp account.');
        }

        $base = rtrim((string) config('whatsapp.graph_api_base'), '/');
        $version = trim((string) config('whatsapp.graph_api_version'), '/');
        $url = "{$base}/{$version}/{$account->business_account_id}/message_templates";
        $params = ['fields' => 'name,language,category,status,components', 'limit' => 100];

        $synced = 0;

        while ($url) {
            $response = Http::withToken((string) $account->access_token)->get($url, $params);

            if (! $response->successful()) {
                throw new RuntimeException(
                    'Meta template sync failed: '.data_get($response->json(), 'error.message', $response->body())
                );
            }

            $json = $response->json() ?? [];

            foreach (data_get($json, 'data', []) as $template) {
                $this->upsert($template);
                $synced++;
            }

            $url = data_get($json, 'paging.next');
            $params = [];
        }

        return $synced;
    }

    /**
     * @param  array<string, mixed>  $template
     */
    protected function upsert(array $template): void
    {
        $name = (string) data_get($template, 'name');
        $language = (string) data_get($template, 'language');
        if ($name === '' || $language === '') {
            return;
        }

        $components = (array) data_get($template, 'components', []);
        $bodyComponent = collect($components)->first(fn ($c) => mb_strtoupper((string) data_get($c, 'type')) === 'BODY');

        WhatsAppTemplate::query()->updateOrCreate(
            ['name' => $name, 'language' => $language],
            [
                'category' => mb_strtolower((string) data_get($template, 'category', '')) ?: null,
                'status' => mb_strtolower((string) data_get($template, 'status', 'pending')),
                'components' => $components,
                'body' => data_get($bodyComponent, 'text'),
            ]
        );
    }
}
