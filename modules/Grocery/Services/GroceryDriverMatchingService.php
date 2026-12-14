<?php

namespace Modules\Grocery\Services;

use App\Helpers\Rides\FetchDriversFromFirebaseHelpers;
use App\Models\Request\Request;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;

/**
 * @group Grocery-Service-Driver-Matching
 *
 * Starts Firebase driver search for grocery delivery trip requests. Reuses the same
 * FetchDriversFromFirebaseHelpers trait as taxi/food dispatch.
 */
class GroceryDriverMatchingService
{
    use FetchDriversFromFirebaseHelpers;

    public function __construct(private readonly Database $database)
    {
    }

    public function dispatch(Request $requestDetail): void
    {
        if ((int) get_settings('grocery_show_on_driver_app') !== 1) {
            return;
        }

        if ($requestDetail->transport_type !== 'grocery') {
            return;
        }

        try {
            $requestDetail->update(['on_search' => true, 'assign_method' => 0]);
            $this->fetchDriversFromFirebase($requestDetail->fresh(['zoneType.zone', 'requestPlace', 'userDetail']), $this->database);
        } catch (\Throwable $e) {
            Log::warning('Grocery driver matching failed', [
                'request_id' => $requestDetail->id,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
