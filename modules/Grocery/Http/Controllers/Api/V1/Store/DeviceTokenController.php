<?php

namespace Modules\Grocery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Grocery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;

/**
 * @group Grocery-Api-Store-Device-Token
 *
 * Store portal FCM / push device token registration.
 */
class DeviceTokenController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsGroceryApiResponse;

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
