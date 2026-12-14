<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Support\Facades\Http;

class PaymongoVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $key = $this->secret($this->isTest('paymongo_environment') ? 'paymongo_test_secret_key' : 'paymongo_live_secret_key');

        // Checkout session id stored by this server when the session was created.
        $sessionId = (string) $payment->gateway_order_id;
        if ($sessionId === '') {
            $this->fail('No Paymongo checkout session for this payment', ['payment' => $payment->id]);
        }

        $res = Http::withBasicAuth($key, '')->acceptJson()->timeout(15)
            ->get('https://api.paymongo.com/v1/checkout_sessions/' . rawurlencode($sessionId));

        $attrs = $res->json('data.attributes') ?? [];
        $paid = null;
        foreach ($attrs['payments'] ?? [] as $p) {
            if (($p['attributes']['status'] ?? '') === 'paid') {
                $paid = $p;
                break;
            }
        }

        if (!$res->ok() || $paid === null) {
            $this->fail('Paymongo checkout session is not paid', ['payment' => $payment->id, 'http' => $res->status()]);
        }

        return new VerifiedPayment(
            'paymongo',
            (string) $paid['id'],
            ((int) ($paid['attributes']['amount'] ?? 0)) / 100,
            strtoupper((string) ($paid['attributes']['currency'] ?? ''))
        );
    }
}
