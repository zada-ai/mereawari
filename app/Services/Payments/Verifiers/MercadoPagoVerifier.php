<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Support\Facades\Http;

class MercadoPagoVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $token = $this->secret($this->isTest('mercadopago_environment') ? 'mercadopago_test_access_token' : 'mercadopago_live_access_token');

        // external_reference was created by this server and stored; the browser's copy is not trusted.
        $reference = (string) ($payment->gateway_order_id ?? '');
        if ($reference === '' || !str_ends_with($reference, '----' . $payment->id)) {
            $this->fail('No Mercado Pago preference stored for this payment', ['payment' => $payment->id]);
        }

        $res = Http::withToken($token)->timeout(15)
            ->get('https://api.mercadopago.com/v1/payments/search', [
                'external_reference' => $reference,
                'status' => 'approved',
            ]);

        $paid = 0.0;
        $currency = null;
        $paymentId = null;
        foreach ($res->json('results') ?? [] as $row) {
            if (($row['status'] ?? '') === 'approved' && ($row['external_reference'] ?? null) === $reference) {
                $paid += (float) ($row['transaction_amount'] ?? 0);
                $currency = $currency ?? ($row['currency_id'] ?? null);
                $paymentId = $paymentId ?? (string) $row['id'];
            }
        }

        if (!$res->ok() || $paymentId === null) {
            $this->fail('No approved Mercado Pago payment found', ['payment' => $payment->id, 'http' => $res->status()]);
        }

        return new VerifiedPayment('mercadopago', $paymentId, $paid, $currency ? strtoupper($currency) : null);
    }
}
