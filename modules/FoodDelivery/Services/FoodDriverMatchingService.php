<?php

namespace Modules\FoodDelivery\Services;

use App\Helpers\Rides\FetchDriversFromFirebaseHelpers;
use App\Models\Request\Request;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;

/**
 * @group Food-Service-Driver-Matching
 *
 * Starts Firebase driver search for food delivery trip requests.
 */
class FoodDriverMatchingService
{
    use FetchDriversFromFirebaseHelpers;

    /**
     * FoodDriverMatchingService constructor.
     *
     * @param  Database  $database
     */
    public function __construct(private readonly Database $database)
    {
    }

    /**
     * Mark the request as searching and fetch nearby eligible drivers from Firebase.
     */
    public function dispatch(Request $requestDetail): void
    {
        if ((int) get_settings('food_show_on_driver_app') !== 1) {
            return;
        }

        if ($requestDetail->transport_type !== 'food') {
            return;
        }

        try {
            $requestDetail->update(['on_search' => true, 'assign_method' => 0]);
            $this->fetchDriversFromFirebase($requestDetail->fresh(['zoneType.zone', 'requestPlace', 'userDetail']), $this->database);
        } catch (\Throwable $e) {
            Log::warning('Food driver matching failed', [
                'request_id' => $requestDetail->id,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
