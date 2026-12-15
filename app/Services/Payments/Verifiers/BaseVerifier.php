<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\PaymentVerificationException;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Support\Facades\Log;

/**
 * A verifier never trusts the browser: it takes the pending payment row (created by this server)
 * and asks the provider, with the server-side secret, whether that exact payment was really paid.
 */
abstract class BaseVerifier
{
    abstract public function verify(PaymentRequest $payment, array $input): VerifiedPayment;

    protected function fail(string $message, array $context = []): never
    {
        Log::warning('payment_verification_failed', array_merge([
            'gateway' => static::class,
            'message' => $message,
        ], $context));

        throw new PaymentVerificationException($message);
    }

    protected function isTest(string $environmentSetting): bool
    {
        return get_payment_settings($environmentSetting) === 'test';
    }

    /** Secret from the admin panel settings, with a .env override. */
    protected function secret(?string $setting, ?string $envName = null): string
    {
        $value = $envName ? (string) env($envName, '') : '';
        if ($value === '' && $setting) {
            $value = (string) get_payment_settings($setting);
        }
        $value = trim($value);

        if ($value === '' || str_starts_with($value, 'Enter ')) {
            $this->fail('Server-side secret key is not configured for this gateway');
        }

        return $value;
    }
}
