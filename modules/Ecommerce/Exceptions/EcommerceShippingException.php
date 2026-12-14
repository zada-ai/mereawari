<?php

namespace Modules\Ecommerce\Exceptions;

use RuntimeException;

/**
 * A seller's parcel cannot be priced for this delivery (no Courier rates for the zone, parcel too
 * large, delivery module missing...). Carries a stable code the apps can show or switch on.
 */
class EcommerceShippingException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message)
    {
        parent::__construct($message);
    }
}
