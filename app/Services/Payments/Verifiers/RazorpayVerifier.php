<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;
use Razorpay\Api\Api;

class RazorpayVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $test = $this->isTest('razor_pay_environment');
        $keyId = $this->secret($test ? 'razor_pay_test_api_key' : 'razor_pay_live_api_key');
        $keySecret = $this->secret($test ? 'razor_pay_test_secrect_key' : 'razor_pay_secrect_key');

        $orderId = (string) ($input['order_id'] ?? $input['razorpay_order_id'] ?? $payment->gateway_order_id ?? '');
        if ($orderId === '') {
            $this->fail('No Razorpay order for this payment', ['payment' => $payment->id]);
        }

        try {
            [$order, $capturedIds] = $this->fetchOrder($keyId, $keySecret, $orderId);
        } catch (\Throwable $e) {
            $this->fail('Razorpay order lookup failed: ' . $e->getMessage(), ['payment' => $payment->id]);
        }

        // The order was created by this server with receipt = order_<payment id>.
        if (($order['receipt'] ?? null) !== 'order_' . $payment->id) {
            $this->fail('Razorpay order belongs to another payment', ['payment' => $payment->id]);
        }

        if (($order['status'] ?? '') !== 'paid') {
            $this->fail('Razorpay order is not paid', ['payment' => $payment->id, 'status' => $order['status'] ?? null]);
        }

        // Prefer the captured payment id as the unique provider reference.
        $reference = $capturedIds[0] ?? $orderId;

        return new VerifiedPayment(
            'razorpay',
            $reference,
            ((int) $order['amount_paid']) / 100,
            strtoupper((string) $order['currency'])
        );
    }

    /**
     * Overridable seam (the SDK talks to Razorpay over curl).
     *
     * @return array{0: array, 1: string[]} the order and the ids of its captured payments
     */
    protected function fetchOrder(string $keyId, string $keySecret, string $orderId): array
    {
        $api = new Api($keyId, $keySecret);
        $order = $api->order->fetch($orderId);

        $captured = [];
        try {
            foreach ($order->payments()->items ?? [] as $p) {
                if (($p['status'] ?? '') === 'captured') {
                    $captured[] = $p['id'];
                }
            }
        } catch (\Throwable $e) {
            // the order id is still a unique, server-verified reference
        }

        return [$order->toArray(), $captured];
    }
}
