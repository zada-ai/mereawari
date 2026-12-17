<?php

namespace Modules\WhatsApp\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Modules\WhatsApp\Http\Requests\UpdateWhatsAppConfigurationRequest;
use Modules\WhatsApp\Repositories\WhatsAppAccountRepository;
use Modules\WhatsApp\Services\WhatsAppConfigService;

class ConfigurationController extends Controller
{
    public function __construct(
        protected WhatsAppConfigService $config,
        protected WhatsAppAccountRepository $accounts,
    ) {}

    public function index(): Response
    {
        $account = $this->accounts->firstOrNewDefault();

        return Inertia::render('whatsapp/admin/configuration/index', [
            'app_for' => config('whatsapp.app_for'),
            'addon_enabled' => $this->config->isAddonEnabled(),
            'webhook_url' => $this->config->webhookUrl(),
            'pingzaar_webhook_url' => $this->config->pingzaarWebhookUrl(),
            'account' => $this->config->accountForDisplay($account->exists ? $account : null),
        ]);
    }

    public function update(UpdateWhatsAppConfigurationRequest $request): JsonResponse
    {
        if (config('whatsapp.app_for') === 'demo') {
            return response()->json(['alertMessage' => 'You are not Authorized'], 403);
        }

        $data = $request->validated();

        $this->config->setAddonEnabled((bool) $data['addon_enabled']);

        $account = $this->accounts->firstOrNewDefault();

        $account->fill([
            'name' => $data['name'] ?? $account->name ?? 'Default',
            'business_account_id' => $data['business_account_id'] ?? null,
            'phone_number_id' => $data['phone_number_id'] ?? null,
            'display_phone_number' => $data['display_phone_number'] ?? null,
            'mode' => $data['mode'],
            'is_active' => (bool) $data['is_active'],
        ]);

        // Only overwrite secrets when a new non-empty value is submitted.
        foreach (['access_token', 'app_secret', 'verify_token'] as $secret) {
            if (filled($data[$secret] ?? null)) {
                $account->{$secret} = $data[$secret];
            }
        }

        // Save dual-provider (Meta + Pingzaar) settings inside meta JSON
        $meta = is_array($account->meta) ? $account->meta : [];
        $meta['provider'] = $data['provider'] ?? ($meta['provider'] ?? 'meta');
        $meta['pingzaar_account'] = trim((string) ($data['pingzaar_account'] ?? ($meta['pingzaar_account'] ?? '')));
        $meta['pingzaar_base_url'] = trim((string) ($data['pingzaar_base_url'] ?? ($meta['pingzaar_base_url'] ?? 'https://wa.pingzaar.com/api/send/whatsapp'))) ?: 'https://wa.pingzaar.com/api/send/whatsapp';
        if (filled($data['pingzaar_secret'] ?? null)) {
            $meta['pingzaar_secret'] = trim((string) $data['pingzaar_secret']);
        }
        if (filled($data['pingzaar_webhook_secret'] ?? null)) {
            $meta['pingzaar_webhook_secret'] = trim((string) $data['pingzaar_webhook_secret']);
        }
        $account->meta = $meta;

        $account->save();

        return response()->json([
            'successMessage' => 'WhatsApp configuration updated successfully.',
            'account' => $this->config->accountForDisplay($account->fresh()),
            'addon_enabled' => $this->config->isAddonEnabled(),
            'webhook_url' => $this->config->webhookUrl(),
            'pingzaar_webhook_url' => $this->config->pingzaarWebhookUrl(),
        ], 201);
    }
}
