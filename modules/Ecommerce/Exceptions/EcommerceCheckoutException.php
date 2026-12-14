<?php

namespace Modules\Ecommerce\Exceptions;

use RuntimeException;

/**
 * Checkout cannot go ahead as asked. `issues` lists what to fix; `quote` is set when the cart or
 * prices changed since the customer's quote so the app can show the fresh totals (HTTP 409).
 */
class EcommerceCheckoutException extends RuntimeException
{
    /**
     * @param  list<array{code: string, message: string, seller_id?: int, line_id?: int}>  $issues
     * @param  array<string, mixed>|null  $quote
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly array $issues = [],
        public readonly ?array $quote = null,
        public readonly int $httpStatus = 422,
    ) {
        parent::__construct($message);
    }
}
