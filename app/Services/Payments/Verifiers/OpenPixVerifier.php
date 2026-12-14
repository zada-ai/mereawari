<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Support\Facades\Http;

class OpenPixVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $apiKey = $this->secret($this->isTest('openpix_environment') ? 'openpix_test_api_key' : 'openpix_live_api_key');

        // The charge was created with correlationID = payment id; the webhook body is never trusted,
        // the charge is read back from OpenPix.
        $res = Http::withHeaders(['Authorization' => $apiKey])->timeout(15)
            ->get('https://api.openpix.com.br/api/v1/charge/' . rawurlencode($payment->id));

        $charge = $res->json('charge') ?? [];
        if (!$res->ok() || ($charge['correlationID'] ?? null) !== $payment->id
            || ($charge['status'] ?? '') !== 'COMPLETED') {
            $this->fail('OpenPix charge is not completed', ['payment' => $payment->id, 'http' => $res->status()]);
        }

        // Charges are always created in BRL centavos.
        return new VerifiedPayment(
            'openpix',
            (string) ($charge['transactionID'] ?? $charge['identifier'] ?? $payment->id),
            ((int) ($charge['value'] ?? 0)) / 100,
            null
        );
    }
}
