<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Support\Facades\Http;

class XenditVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $key = $this->secret(get_payment_settings('xendi_pay_environment') === 'test' ? 'xendi_pay_test_api_key' : 'xendit_pay_live_api_key');

        // Invoice id stored on THIS payment when the invoice was created (not on the user record).
        $invoiceId = (string) $payment->gateway_order_id;
        if ($invoiceId === '') {
            $this->fail('No Xendit invoice for this payment', ['payment' => $payment->id]);
        }

        $res = Http::withBasicAuth($key, '')->acceptJson()->timeout(15)
            ->get('https://api.xendit.co/v2/invoices/' . rawurlencode($invoiceId));

        $inv = $res->json() ?? [];
        if (!$res->ok() || isset($inv['error_code']) || !in_array($inv['status'] ?? '', ['PAID', 'SETTLED'], true)) {
            $this->fail('Xendit invoice is not paid', ['payment' => $payment->id, 'http' => $res->status()]);
        }

        if (!str_starts_with((string) ($inv['external_id'] ?? ''), 'xendit_' . $payment->id)) {
            $this->fail('Xendit invoice belongs to another payment', ['payment' => $payment->id]);
        }

        return new VerifiedPayment(
            'xendit',
            (string) ($inv['id'] ?? $invoiceId),
            (float) ($inv['paid_amount'] ?? $inv['amount'] ?? 0),
            strtoupper((string) ($inv['currency'] ?? ''))
        );
    }
}
