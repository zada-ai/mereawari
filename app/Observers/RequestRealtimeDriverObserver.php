<?php

namespace App\Observers;

use App\Models\Request\Request;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;

/**
 * Keeps requests/{id}/driver_id and owner_id in the Realtime Database in step with requests.driver_id.
 *
 * The Realtime Database rules let a driver read / update a ride only when the ride node names them
 * (driver_id; a fleet owner by owner_id), and only the server (Admin SDK, which bypasses rules) may set that field. Doing it from a model
 * event covers EVERY way a driver gets attached to a ride (app accept, dispatcher / agent / owner / franchise
 * assignment, re-assignment) without touching each flow.
 */
class RequestRealtimeDriverObserver
{
    public function saved(Request $request): void
    {
        if (! $request->wasChanged('driver_id') && ! ($request->wasRecentlyCreated && $request->driver_id)) {
            return;
        }

        self::sync($request);
    }

    /**
     * Write (or clear) the driver on the ride node. Never throws: a Firebase outage must not break assignment.
     */
    public static function sync(Request $request): void
    {
        try {
            $node = app(Database::class)->getReference('requests/' . $request->id);

            if ($request->driver_id) {
                // A finished ride's node is deleted by the flows that end it: do not resurrect it.
                if ($request->is_completed || $request->is_cancelled) {
                    return;
                }

                $ownerId = $request->driverDetail?->owner_id;

                // One atomic update; a null value removes the key.
                $node->update([
                    'driver_id' => (int) $request->driver_id,
                    'owner_id' => $ownerId ? (int) $ownerId : null,
                ]);

                return;
            }

            // Driver removed: revoke the previous driver's / owner's access, but only if the node still exists.
            if ($node->getSnapshot()->exists()) {
                $node->update(['driver_id' => null, 'owner_id' => null]);
            }
        } catch (\Throwable $e) {
            Log::warning('realtime_driver_sync_failed', ['request' => $request->id, 'error' => $e->getMessage()]);
        }
    }
}
