<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;

class FedaPayVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $test = $this->isTest('fedapay_environment');
        $key = $this->secret($test ? 'fedapay_test_secret_key' : 'fedapay_live_secret_key');

        $transactionId = (string) ($input['id'] ?? '');
        if ($transactionId === '') {
            $this->fail('FedaPay transaction id missing', ['payment' => $payment->id]);
        }

        try {
            $tx = $this->retrieve($key, $test ? 'sandbox' : 'live', $transactionId);
        } catch (\Throwable $e) {
            $this->fail('FedaPay lookup failed: ' . $e->getMessage(), ['payment' => $payment->id]);
        }

        // Any approved FedaPay transaction is not enough: it must be the one created for THIS payment.
        if (($tx['description'] ?? '') !== 'Payment For ' . $payment->id) {
            $this->fail('FedaPay transaction belongs to another payment', ['payment' => $payment->id]);
        }

        if (($tx['status'] ?? '') !== 'approved') {
            $this->fail('FedaPay transaction is not approved', ['payment' => $payment->id, 'status' => $tx['status'] ?? null]);
        }

        return new VerifiedPayment(
            'fedapay',
            (string) ($tx['id'] ?? $transactionId),
            (float) ($tx['amount'] ?? 0),
            strtoupper((string) ($tx['currency']['iso'] ?? ''))
        );
    }

    /** Overridable seam (the SDK talks to FedaPay over curl). */
    protected function retrieve(string $key, string $environment, string $id): array
    {
        \FedaPay\FedaPay::setApiKey($key);
        \FedaPay\FedaPay::setEnvironment($environment);
        $tx = \FedaPay\Transaction::retrieve($id, [], []);

        return [
            'id' => $tx->id,
            'status' => $tx->status,
            'amount' => $tx->amount,
            'description' => $tx->description,
            'currency' => ['iso' => $tx->currency->iso ?? null],
        ];
    }
}
