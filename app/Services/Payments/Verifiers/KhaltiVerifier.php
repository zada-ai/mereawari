<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Support\Facades\Http;

class KhaltiVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $key = $this->secret(
            $this->isTest('khalti_pay_environment') ? 'khalti_pay_test_server_secret_key' : 'khalti_pay_live_server_secret_key',
            'KHALTI_SECRET_KEY'
        );

        $token = (string) ($input['token'] ?? '');
        if ($token === '') {
            $this->fail('Khalti token missing', ['payment' => $payment->id]);
        }

        $expectedPaisa = (int) round(((float) $payment->amount) * 100);

        // Khalti confirms the token for exactly this amount, or rejects it.
        $res = Http::withHeaders(['Authorization' => 'Key ' . $key])->asForm()->timeout(15)
            ->post('https://khalti.com/api/v2/payment/verify/', ['token' => $token, 'amount' => $expectedPaisa]);

        $data = $res->json() ?? [];
        if (!$res->ok() || empty($data['idx']) || (int) ($data['amount'] ?? 0) < $expectedPaisa) {
            $this->fail('Khalti payment could not be verified', ['payment' => $payment->id, 'http' => $res->status()]);
        }

        // The widget sets product_identity to this payment's id.
        if (($data['product_identity'] ?? null) !== $payment->id) {
            $this->fail('Khalti payment belongs to another payment', ['payment' => $payment->id]);
        }

        // NPR implied by Khalti: no currency to compare.
        return new VerifiedPayment('khalti', (string) $data['idx'], ((int) $data['amount']) / 100, null);
    }
}
