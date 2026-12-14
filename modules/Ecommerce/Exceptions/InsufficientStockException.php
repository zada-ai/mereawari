<?php

namespace Modules\Ecommerce\Exceptions;

use RuntimeException;

/**
 * @group Ecommerce-Exception
 *
 * Thrown when a reservation asks for more units than a variant has available.
 */
class InsufficientStockException extends RuntimeException
{
    public function __construct(public readonly int $variantId, public readonly int $requested, public readonly int $available)
    {
        parent::__construct("Only {$available} unit(s) left for variant {$variantId}, {$requested} requested.");
    }
}
