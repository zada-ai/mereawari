<?php

namespace App\Services\Payments;

/**
 * Result of asking a payment provider (server to server) whether a payment really happened.
 * Only a verifier may create one; settlement refuses to run without it.
 */
class VerifiedPayment
{
    public function __construct(
        public readonly string $gateway,
        public readonly string $reference,
        public readonly float $amount,
        public readonly ?string $currency = null,
        public readonly array $meta = []
    ) {
    }
}
