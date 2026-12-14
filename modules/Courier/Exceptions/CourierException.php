<?php

namespace Modules\Courier\Exceptions;

use RuntimeException;

/**
 * Domain failure with a stable machine-readable code the apps can switch on
 * (e.g. already_claimed, job_cap_reached, pickup_pending).
 */
class CourierException extends RuntimeException
{
    public function __construct(public readonly string $errorCode, string $message, public readonly int $httpStatus = 422)
    {
        parent::__construct($message);
    }

    public static function alreadyClaimed(): self
    {
        return new self('already_claimed', 'This job is no longer available.', 409);
    }

    public static function notEligible(): self
    {
        return new self('driver_not_eligible', 'Your account is not enabled for courier jobs.', 403);
    }

    public static function taxiTripInProgress(): self
    {
        return new self('taxi_trip_in_progress', 'Finish your current taxi trip before taking courier jobs.', 409);
    }

    public static function codBlocked(): self
    {
        return new self('cod_blocked', 'Settle the cash you owe before taking jobs that involve cash.', 403);
    }

    public static function jobCapReached(int $cap): self
    {
        return new self('job_cap_reached', "You can hold at most {$cap} courier jobs at once.", 409);
    }
}
