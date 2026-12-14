<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Support\Facades\Http;

class FlexpaieVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $token = $this->secret($this->isTest('flexpaie_environment') ? 'flexpaie_test_bearer_token' : 'flexpaie_production_bearer_token');

        // orderNumber returned by FlexPay when this server started the payment.
        $orderNumber = (string) $payment->gateway_order_id;
        if ($orderNumber === '') {
            $this->fail('No FlexPay order for this payment', ['payment' => $payment->id]);
        }

        $res = Http::withToken($token)->timeout(15)
            ->get('https://backend.flexpay.cd/api/rest/v1/check/' . rawurlencode($orderNumber));

        $tx = $res->json('transaction') ?? [];
        // FlexPay: status "0" = paid, "1" = failed, "2" = waiting.
        if (!$res->ok() || (string) $res->json('code') !== '0' || (string) ($tx['status'] ?? '') !== '0'
            || ($tx['reference'] ?? null) !== 'TXN_' . $payment->id) {
            $this->fail('FlexPay transaction is not paid', ['payment' => $payment->id, 'http' => $res->status()]);
        }

        return new VerifiedPayment(
            'flexpaie',
            $orderNumber,
            (float) ($tx['amount'] ?? 0),
            strtoupper((string) ($tx['currency'] ?? ''))
        );
    }
}
