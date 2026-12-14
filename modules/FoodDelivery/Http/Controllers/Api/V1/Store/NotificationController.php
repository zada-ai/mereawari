<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Kreait\Firebase\Contract\Auth as FirebaseAuth;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Store-Api-Notifications
 *
 * Firebase custom token for mobile store realtime order listeners.
 */
class NotificationController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * NotificationController constructor.
     *
     * @param StorePortalContext $portal
     * @param FirebaseAuth $firebaseAuth
     */
    public function __construct(
        private readonly StorePortalContext $portal,
        private readonly FirebaseAuth $firebaseAuth,
    ) {
    }

    /**
     * Issue a Firebase custom token scoped to the active branch (`store_id` claim).
     *
     * Mobile clients sign in with this token then listen to:
     * `food-store-orders/{storeId}`, `food-store-notifications/{storeId}`,
     * and `food-store-stats/{storeId}` (same paths as the web portal).
     */
    public function firebaseToken(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreOrders($portal);

        $store = $this->portal->resolveCurrentStore();
        $userId = (int) auth()->id();

        try {
            $token = $this->firebaseAuth->createCustomToken('food_store_user_'.$userId, [
                'store_id' => (int) $store->id,
                'store_portal' => true,
            ]);

            return $this->success([
                'token' => $token->toString(),
                'store_id' => (int) $store->id,
                // Same source as store portal `orderAutoCancelMins`.
                'order_auto_cancel_mins' => max((int) (get_settings('food_order_auto_cancel_mins') ?: 15), 1),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to create Firebase session for realtime orders.',
            ], 503);
        }
    }
}
