<?php

namespace App\Services\Payments\Verifiers;

use App\Models\Payment\PaymentRequest;
use App\Services\Payments\VerifiedPayment;

class StripeVerifier extends BaseVerifier
{
    public function verify(PaymentRequest $payment, array $input): VerifiedPayment
    {
        $key = $this->secret($this->isTest('stripe_environment') ? 'stripe_test_secret_key' : 'stripe_live_secret_key');

        $sessionId = (string) ($input['session_id'] ?? $payment->gateway_order_id ?? '');
        if ($sessionId === '') {
            $this->fail('No Stripe checkout session for this payment', ['payment' => $payment->id]);
        }

        try {
            $session = $this->retrieveSession($key, $sessionId);
        } catch (\Throwable $e) {
            $this->fail('Stripe session lookup failed: ' . $e->getMessage(), ['payment' => $payment->id]);
        }

        // The session must have been created for THIS payment (set server-side at checkout creation).
        $owner = $session->client_reference_id ?? ($session->metadata['payment_id'] ?? null);
        if ($owner !== $payment->id) {
            $this->fail('Stripe session belongs to another payment', ['payment' => $payment->id]);
        }

        if (($session->payment_status ?? '') !== 'paid') {
            $this->fail('Stripe session is not paid', ['payment' => $payment->id, 'status' => $session->payment_status ?? null]);
        }

        return new VerifiedPayment(
            'stripe',
            (string) ($session->payment_intent ?? $session->id),
            ((int) $session->amount_total) / 100,
            strtoupper((string) $session->currency)
        );
    }

    /** Overridable seam (the SDK talks to Stripe over curl). */
    protected function retrieveSession(string $key, string $sessionId)
    {
        return (new \Stripe\StripeClient($key))->checkout->sessions->retrieve($sessionId);
    }
}
