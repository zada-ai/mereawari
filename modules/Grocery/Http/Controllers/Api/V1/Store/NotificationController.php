<?php

namespace Modules\Grocery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Kreait\Firebase\Contract\Auth as FirebaseAuth;
use Modules\Grocery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Grocery\Http\Controllers\Api\Concerns\FormatsGroceryApiResponse;
use Modules\Grocery\Services\StorePortalContext;

/**
 * @group Grocery-Store-Api-Notifications
 *
 * Firebase custom token for mobile store realtime order listeners.
 */
class NotificationController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsGroceryApiResponse;

    public function __construct(
        private readonly StorePortalContext $portal,
        private readonly FirebaseAuth $firebaseAuth,
    ) {
    }

    /**
     * Issue a Firebase custom token scoped to the active branch (`store_id` claim).
     *
     * Mobile clients sign in with this token then listen to:
     * `grocery-store-orders/{storeId}`, `grocery-store-notifications/{storeId}`,
     * and `grocery-store-stats/{storeId}` (same paths as the web portal).
     */
    public function firebaseToken(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreOrders($portal);

        $store = $this->portal->resolveCurrentStore();
        $userId = (int) auth()->id();

        try {
            $token = $this->firebaseAuth->createCustomToken('grocery_store_user_'.$userId, [
                'store_id' => (int) $store->id,
                'store_portal' => true,
            ]);

            return $this->success([
                'token' => $token->toString(),
                'store_id' => (int) $store->id,
                'order_auto_cancel_mins' => max((int) (get_settings('grocery_order_auto_cancel_mins') ?: 15), 1),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to create Firebase session for realtime orders.',
            ], 503);
        }
    }
}
