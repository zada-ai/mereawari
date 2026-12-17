<?php

namespace Modules\WhatsApp\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateWhatsAppConfigurationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'addon_enabled' => ['required', 'boolean'],
            'name' => ['nullable', 'string', 'max:120'],
            'business_account_id' => ['nullable', 'string', 'max:64'],
            'phone_number_id' => ['nullable', 'string', 'max:64'],
            'display_phone_number' => ['nullable', 'string', 'max:32'],
            'access_token' => ['nullable', 'string', 'max:2048'],
            'app_secret' => ['nullable', 'string', 'max:512'],
            'verify_token' => ['nullable', 'string', 'max:255'],
            'mode' => ['required', 'in:test,production'],
            'is_active' => ['required', 'boolean'],
            'provider' => ['nullable', 'in:meta,pingzaar,both'],
            'pingzaar_secret' => ['nullable', 'string', 'max:512'],
            'pingzaar_account' => ['nullable', 'string', 'max:255'],
            'pingzaar_base_url' => ['nullable', 'url', 'max:512'],
            'pingzaar_webhook_secret' => ['nullable', 'string', 'max:255'],
        ];
    }
}
