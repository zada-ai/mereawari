<?php

namespace Modules\Courier\Events;

/**
 * Something happened to a courier job that serves another module's record (claimed, picked up, delivered,
 * failed, cancelled, expired, re-pooled...). Carries only the link, never state: listeners read the job itself,
 * so a duplicated or late event is harmless. Fired after the change has committed.
 */
class CourierSourceChanged
{
    public function __construct(
        public readonly string $sourceType,
        public readonly string $sourceId,
        public readonly string $leg,
        public readonly string $courierOrderId,
    ) {
    }
}
