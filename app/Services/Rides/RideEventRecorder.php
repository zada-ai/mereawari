<?php

namespace App\Services\Rides;

/**
 * Backward-compatible alias for RideEventLogger (older call sites).
 */
class RideEventRecorder
{
    public static function record(
        string $requestId,
        string $event,
        ?string $actorType = 'system',
        ?int $actorId = null,
        ?array $payload = null,
        $occurredAt = null
    ): void {
        RideEventLogger::log(
            $requestId,
            $event,
            $actorType,
            $actorId,
            $payload ?? [],
            $occurredAt
        );
    }
}
