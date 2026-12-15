<?php

namespace Modules\Ecommerce\Enums;

enum EcommercePaymentMethod: string
{
    case Cod = 'cod';
    case Wallet = 'wallet';
    /** Card / UPI / etc. through the shared payment gateway; the order waits as `pending_payment` until it settles. */
    case Online = 'online';
}
