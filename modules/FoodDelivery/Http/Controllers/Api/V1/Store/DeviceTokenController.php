<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;

/**
 * @group Food-Api-Store-Device-Token
 *
 * Store portal FCM / push device token registration.
 */
class DeviceTokenController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * Update the authenticated store user's FCM device token.
     *
     * @bodyParam device_token string required Push device token (max 500).
     */
    public function update(Request $request): JsonResponse
    {
        $this->authorizeStorePortal();

        $validated = $request->validate([
            'device_token' => ['required', 'string', 'max:500'],
        ]);

        $user = auth()->user();
        $user->update(['fcm_token' => $validated['device_token']]);

        return response()->json([
            'success' => true,
            'message' => 'Device token updated.',
        ]);
    }
}
