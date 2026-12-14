<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Support\Facades\Http;

class MyFatooraVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $test = $this->isTest('myfatoora_environment');
        $token = $this->secret($test ? 'myfatoora_test_token' : 'myfatoora_live_token');

        $invoiceId = (string) $payment->gateway_order_id; // InvoiceId returned by ExecutePayment on this server
        if ($invoiceId === '') {
            $this->fail('No MyFatoorah invoice for this payment', ['payment' => $payment->id]);
        }

        $currency = $payment->currency;
        if ($test) {
            $base = 'https://apitest.myfatoorah.com/v2/';
        } elseif ($currency == 'SAU') {
            $base = 'https://api-sa.myfatoorah.com/v2/';
        } elseif ($currency == 'QAT') {
            $base = 'https://api-qa.myfatoorah.com/v2/';
        } else {
            $base = 'https://api.myfatoorah.com/v2/';
        }

        $res = Http::withToken($token)->timeout(15)
            ->post($base . 'GetPaymentStatus', ['Key' => $invoiceId, 'KeyType' => 'InvoiceId']);

        $data = $res->json('Data') ?? [];
        if (!$res->ok() || !$res->json('IsSuccess') || ($data['InvoiceStatus'] ?? '') !== 'Paid'
            || (string) ($data['InvoiceId'] ?? '') !== $invoiceId) {
            $this->fail('MyFatoorah invoice is not paid', ['payment' => $payment->id, 'http' => $res->status()]);
        }

        // InvoiceValue was set to the amount due when the invoice was created.
        return new VerifiedPayment('myfatoora', $invoiceId, (float) ($data['InvoiceValue'] ?? 0), null);
    }
}
