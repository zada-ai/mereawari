<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;
use Srmklive\PayPal\Services\PayPal as PayPalClient;

class PayPalVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $orderId = (string) ($input['token'] ?? '');

        // The returned order must be the one this server created for this payment.
        if ($orderId === '' || $orderId !== (string) $payment->gateway_order_id) {
            $this->fail('PayPal order does not belong to this payment', ['payment' => $payment->id]);
        }

        $order = $this->captureOrReadOrder($orderId);

        if (($order['status'] ?? '') !== 'COMPLETED') {
            $this->fail('PayPal order is not completed', ['payment' => $payment->id, 'status' => $order['status'] ?? null]);
        }

        $capture = $order['purchase_units'][0]['payments']['captures'][0] ?? null;
        if (!$capture || ($capture['status'] ?? '') !== 'COMPLETED') {
            $this->fail('PayPal capture is not completed', ['payment' => $payment->id]);
        }

        return new VerifiedPayment(
            'paypal',
            (string) $capture['id'],
            (float) ($capture['amount']['value'] ?? 0),
            strtoupper((string) ($capture['amount']['currency_code'] ?? ''))
        );
    }

    /** Overridable seam: capture the approved order, or read it if it was already captured. */
    protected function captureOrReadOrder(string $orderId): array
    {
        $provider = new PayPalClient;
        $provider->setApiCredentials(config('paypal'));
        $provider->getAccessToken();

        $order = $provider->capturePaymentOrder($orderId);

        // Already captured (return URL reloaded, or webhook got there first): read the order instead.
        if (!isset($order['status']) || $order['status'] !== 'COMPLETED') {
            $order = $provider->showOrderDetails($orderId);
        }

        return $order;
    }
}
