<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Support\Facades\Http;

class PaystackVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $key = $this->secret($this->isTest('paystack_environment') ? 'paystack_test_secret_key' : 'paystack_production_secret_key');

        $reference = (string) ($input['reference'] ?? $input['trxref'] ?? '');
        // The checkout page sets ref = <payment id>-<timestamp>; a reference of another payment is refused.
        if ($reference === '' || !str_starts_with($reference, $payment->id . '-')) {
            $this->fail('Paystack reference does not belong to this payment', ['payment' => $payment->id]);
        }

        $res = Http::withToken($key)->timeout(15)
            ->get('https://api.paystack.co/transaction/verify/' . rawurlencode($reference));

        $data = $res->json('data') ?? [];
        if (!$res->ok() || !$res->json('status') || ($data['status'] ?? '') !== 'success'
            || ($data['reference'] ?? null) !== $reference) {
            $this->fail('Paystack transaction is not successful', ['payment' => $payment->id, 'http' => $res->status()]);
        }

        return new VerifiedPayment(
            'paystack',
            (string) $data['id'],
            ((int) $data['amount']) / 100,
            strtoupper((string) ($data['currency'] ?? ''))
        );
    }
}
