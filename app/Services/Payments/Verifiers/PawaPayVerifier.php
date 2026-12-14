<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\PawaPayService;
use App\Services\Payments\VerifiedPayment;

class PawaPayVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        if (!$payment->pawapay_deposit_id) {
            $this->fail('No PawaPay deposit for this payment', ['payment' => $payment->id]);
        }

        try {
            $response = $this->deposit((string) $payment->pawapay_deposit_id);
        } catch (\Throwable $e) {
            $this->fail('PawaPay lookup failed: ' . $e->getMessage(), ['payment' => $payment->id]);
        }

        // The webhook/status call only says WHICH deposit to look at; the state is read from PawaPay.
        $body = $response->json();
        $deposit = (is_array($body) && isset($body[0]) && is_array($body[0])) ? $body[0] : (array) $body;
        $status = strtoupper((string) ($deposit['status'] ?? ''));

        if (!$response->successful() || $status !== 'COMPLETED'
            || (string) ($deposit['depositId'] ?? '') !== (string) $payment->pawapay_deposit_id) {
            $this->fail('PawaPay deposit is not completed', ['payment' => $payment->id, 'status' => $status]);
        }

        return new VerifiedPayment(
            'pawapay',
            (string) $deposit['depositId'],
            (float) ($deposit['depositedAmount'] ?? $deposit['requestedAmount'] ?? $deposit['amount'] ?? 0),
            strtoupper((string) ($deposit['currency'] ?? ''))
        );
    }

    /** Overridable seam. */
    protected function deposit(string $depositId)
    {
        return app(PawaPayService::class)->getDeposit($depositId);
    }
}
