<?php

namespace Modules\Ecommerce\Exceptions;

use RuntimeException;

/** An order action is not allowed in the sub-order's current state (HTTP 409) or target missing (404). */
class EcommerceOrderException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $httpStatus = 409)
    {
        parent::__construct($message);
    }
}
