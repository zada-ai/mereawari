<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;
use Illuminate\Support\Facades\Http;

class CashfreeVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $test = get_payment_settings('cash_free_environment') === 'test';
        $appId = $this->secret($test ? 'cash_free_app_id' : 'cash_free_production_app_id');
        $secret = $this->secret($test ? 'cash_free_secret_key' : 'cash_free_production_secret_key');
        $base = $test ? 'https://sandbox.cashfree.com/pg' : 'https://api.cashfree.com/pg';

        // The order was created by this server with order_id = order_<payment id>.
        $orderId = 'order_' . $payment->id;

        $res = Http::withHeaders([
            'x-client-id' => $appId,
            'x-client-secret' => $secret,
            'x-api-version' => '2022-01-01',
        ])->timeout(15)->get($base . '/orders/' . $orderId);

        $order = $res->json() ?? [];
        if (!$res->ok() || ($order['order_id'] ?? null) !== $orderId || ($order['order_status'] ?? '') !== 'PAID') {
            $this->fail('Cashfree order is not paid', ['payment' => $payment->id, 'http' => $res->status()]);
        }

        return new VerifiedPayment(
            'cashfree',
            (string) ($order['cf_order_id'] ?? $orderId),
            (float) ($order['order_amount'] ?? 0),
            strtoupper((string) ($order['order_currency'] ?? ''))
        );
    }
}
