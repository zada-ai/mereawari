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
        ];
    }
}
