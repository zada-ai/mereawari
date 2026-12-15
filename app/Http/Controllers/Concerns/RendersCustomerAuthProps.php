<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Country;
use App\Models\ThirdPartySetting;
use App\Transformers\CountryTransformer;
use Illuminate\Support\Facades\Schema;

/**
 * @group Storefront-Concerns
 *
 * Shared "sign in" Inertia props for customer storefront pages (countries, default
 * dial code, social/firebase login flags) — identical across modules since the
 * customer account is one shared User table. Consumed by CustomerLoginForm.vue /
 * useCustomerAuth.js (resources/js/Components, resources/js/composables).
 */
trait RendersCustomerAuthProps
{
    /**
     * @return array<string, mixed>
     */
    protected function customerAuthProps(): array
    {
        $query = Country::active()->get();
        $countries = fractal($query, new CountryTransformer);
        $result = json_decode($countries->toJson(), true);

        $defaultCountry = Country::active()
            ->where('code', get_settings('default_country_code_for_mobile_app'))
            ->first();

        $enableFirebaseOtp = get_active_sms_settings() === 'enable_firebase_otp';

        $social = [];
        if (Schema::hasTable('third_party_settings')) {
            $social = ThirdPartySetting::where('module', 'social-auth')->pluck('value', 'name')->toArray();
        }

        return [
            'countries' => $result['data'] ?? [],
            'default_dial_code' => $defaultCountry?->dial_code,
            'default_flag' => $defaultCountry?->flag,
            'default_country_id' => $defaultCountry?->id,
            'app_for' => env('APP_FOR'),
            'enable_firebase_otp' => $enableFirebaseOtp,
            'enable_google_social_login' => (string) ($social['enable_google_social_login'] ?? '0') === '1',
            'enable_facebook_social_login' => (string) ($social['enable_facebook_social_login'] ?? '0') === '1',
            'enable_apple_social_login' => (string) ($social['enable_apple_social_login'] ?? '0') === '1',
            'firebaseConfig' => [
                'apiKey' => get_firebase_settings('firebase_api_key'),
                'authDomain' => get_firebase_settings('firebase_auth_domain'),
                'databaseURL' => get_firebase_settings('firebase_database_url'),
                'projectId' => get_firebase_settings('firebase_project_id'),
                'storageBucket' => get_firebase_settings('firebase_storage_bucket'),
                'messagingSenderId' => get_firebase_settings('firebase_messaging_sender_id'),
                'appId' => get_firebase_settings('firebase_app_id'),
            ],
        ];
    }
}
