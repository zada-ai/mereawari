<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Kreait\Firebase\Contract\Auth as FirebaseAuth;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\FoodDelivery\Services\FoodStoreNotificationService;

/**
 * @group Food-Store-Notifications
 *
 * Store portal Firebase session token and realtime notification clearing.
 */
class NotificationController extends Controller
{
    use ResolvesStorePortal;

    /**
     * NotificationController constructor.
     *
     * @param FoodStoreNotificationService $notifications
     * @param FirebaseAuth $firebaseAuth
     */
    public function __construct(
        private readonly FoodStoreNotificationService $notifications,
        private readonly FirebaseAuth $firebaseAuth,
    ) {
    }

    /**
     * Create a Firebase custom token for realtime store order notifications.
     */
    public function firebaseToken(): JsonResponse
    {
        if ($response = $this->requireOrderAccess()) {
            return $response;
        }

        $store = $this->ownedStore();
        $userId = (int) auth()->id();

        try {
            $token = $this->firebaseAuth->createCustomToken('food_store_user_'.$userId, [
                'store_id' => (int) $store->id,
                'store_portal' => true,
            ]);

            return response()->json([
                'token' => $token->toString(),
                'store_id' => (int) $store->id,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'Unable to create Firebase session for realtime orders.',
            ], 503);
        }
    }

    /**
     * Clear all store portal notifications for the active branch.
     */
    public function clearAll(): JsonResponse
    {
        if ($response = $this->requireOrderAccess()) {
            return $response;
        }

        $store = $this->ownedStore();
        $this->notifications->clearStoreNotifications((int) $store->id);

        return response()->json(['success' => true]);
    }

    /**
     * Clear a single store portal notification by id.
     */
    public function destroy(string $notificationId): JsonResponse
    {
        if ($response = $this->requireOrderAccess()) {
            return $response;
        }

        $store = $this->ownedStore();
        $this->notifications->clearNotification((int) $store->id, $notificationId);

        return response()->json(['success' => true]);
    }
}
