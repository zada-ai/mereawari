<?php

namespace Modules\WhatsApp\Services;

use App\Models\Setting;
use Modules\WhatsApp\Config\Settings as WhatsAppSettings;
use Modules\WhatsApp\Models\WhatsAppAccount;
use Modules\WhatsApp\Repositories\WhatsAppAccountRepository;

class WhatsAppConfigService
{
    public function __construct(
        protected WhatsAppAccountRepository $accounts
    ) {}

    public function isAddonEnabled(): bool
    {
        return (int) get_settings(config('whatsapp.setting_key', 'whatsapp-addon')) === 1;
    }

    public function setAddonEnabled(bool $enabled): void
    {
        $definition = WhatsAppSettings::definitions()['whatsapp-addon'];

        Setting::updateOrCreate(
            ['name' => 'whatsapp-addon'],
            [
                'category' => WhatsAppSettings::CATEGORY,
                'value' => $enabled ? '1' : '0',
                'field' => $definition['field'],
                'option_value' => $definition['option_value'] ?? null,
                'group_name' => null,
            ]
        );

        Setting::clearSettingsCache();
    }

    public function webhookUrl(): string
    {
        return rtrim((string) config('app.url'), '/').config('whatsapp.webhook_path', '/api/v1/whatsapp/webhook');
    }

    public function pingzaarWebhookUrl(): string
    {
        return rtrim((string) config('app.url'), '/').'/api/v1/whatsapp/webhook/pingzaar';
    }

    public function activeAccount(): ?WhatsAppAccount
    {
        return $this->accounts->active();
    }

    /**
     * Mask secrets for admin display. Never returns raw encrypted values.
     *
     * @return array<string, mixed>
     */
    public function accountForDisplay(?WhatsAppAccount $account = null): array
    {
        $account ??= $this->accounts->firstOrNewDefault();
        $meta = is_array($account->meta) ? $account->meta : [];
        $pzSecret = (string) ($meta['pingzaar_secret'] ?? '');
        $pzWebhookSecret = (string) ($meta['pingzaar_webhook_secret'] ?? '');

        return [
            'id' => $account->id,
            'name' => $account->name ?? 'Default',
            'business_account_id' => $account->business_account_id,
            'phone_number_id' => $account->phone_number_id,
            'display_phone_number' => $account->display_phone_number,
            'mode' => $account->mode ?? 'test',
            'is_active' => (bool) ($account->is_active ?? false),
            'access_token_set' => filled($account->access_token),
            'app_secret_set' => filled($account->app_secret),
            'verify_token_set' => filled($account->verify_token),
            'access_token_masked' => $this->mask($account->access_token),
            'app_secret_masked' => $this->mask($account->app_secret),
            'verify_token_masked' => $this->mask($account->verify_token),
            'provider' => $meta['provider'] ?? 'meta',
            'pingzaar_account' => $meta['pingzaar_account'] ?? '',
            'pingzaar_base_url' => $meta['pingzaar_base_url'] ?? 'https://wa.pingzaar.com/api/send/whatsapp',
            'pingzaar_secret_set' => $pzSecret !== '',
            'pingzaar_secret_masked' => $this->mask($pzSecret),
            'pingzaar_webhook_secret_set' => $pzWebhookSecret !== '',
            'pingzaar_webhook_secret_masked' => $this->mask($pzWebhookSecret),
        ];
    }

    protected function mask(?string $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $len = strlen($value);

        if ($len <= 8) {
            return str_repeat('*', $len);
        }

        return substr($value, 0, 4).str_repeat('*', max(4, $len - 8)).substr($value, -4);
    }
}
