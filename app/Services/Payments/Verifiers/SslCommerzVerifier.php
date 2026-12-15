<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Support\Facades\Http;

class SslCommerzVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $valId = (string) ($input['val_id'] ?? '');
        if ($valId === '') {
            $this->fail('SSLCommerz val_id missing', ['payment' => $payment->id]);
        }

        $storeId = $this->secret('sslcommerz_store_id');
        $storePasswd = $this->secret('sslcommerz_store_password');
        $url = get_payment_settings('sslcommerz_environment') === 'production'
            ? 'https://securepay.sslcommerz.com/validator/api/validationserverAPI.php'
            : 'https://sandbox.sslcommerz.com/validator/api/validationserverAPI.php';

        $res = Http::timeout(15)->get($url, [
            'val_id' => $valId, 'store_id' => $storeId, 'store_passwd' => $storePasswd, 'v' => 1, 'format' => 'json',
        ]);

        $r = $res->json() ?? [];
        if (!$res->ok() || !in_array($r['status'] ?? '', ['VALID', 'VALIDATED'], true)) {
            $this->fail('SSLCommerz validation failed', ['payment' => $payment->id, 'http' => $res->status()]);
        }

        // The validated transaction must be the one started for THIS payment - the amount and currency
        // are read from SSLCommerz's answer, never from the request.
        if (($r['tran_id'] ?? null) !== $payment->id) {
            $this->fail('SSLCommerz transaction belongs to another payment', ['payment' => $payment->id]);
        }

        return new VerifiedPayment(
            'sslcommerz',
            (string) ($r['bank_tran_id'] ?? $valId),
            (float) ($r['amount'] ?? 0),
            strtoupper((string) ($r['currency'] ?? ''))
        );
    }
}
