<?php

namespace Modules\Ecommerce\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Kreait\Firebase\Contract\Auth as FirebaseAuth;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\FormatsEcommerceApiResponse;
use Modules\Ecommerce\Services\StorePortalContext;

/**
 * @group Ecommerce-Store-Api-Notifications
 *
 * Firebase custom token for mobile store realtime order listeners.
 */
class NotificationController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsEcommerceApiResponse;

    public function __construct(
        private readonly StorePortalContext $portal,
        private readonly FirebaseAuth $firebaseAuth,
    ) {
    }

    /**
     * Issue a Firebase custom token scoped to the active branch (`store_id` claim).
     *
     * Mobile clients sign in with this token then listen to:
     * `ecommerce-store-orders/{storeId}`, `ecommerce-store-notifications/{storeId}`,
     * and `ecommerce-store-stats/{storeId}` (same paths as the web portal).
     */
    public function firebaseToken(): JsonResponse
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreOrders($portal);

        $store = $this->portal->resolveCurrentStore();
        $userId = (int) auth()->id();

        try {
            $token = $this->firebaseAuth->createCustomToken('ecommerce_store_user_'.$userId, [
                'store_id' => (int) $store->id,
                'store_portal' => true,
            ]);

            return $this->success([
                'token' => $token->toString(),
                'store_id' => (int) $store->id,
                'order_auto_cancel_mins' => max((int) (get_settings('ecommerce_order_auto_cancel_mins') ?: 15), 1),
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Unable to create Firebase session for realtime orders.',
            ], 503);
        }
    }
}
