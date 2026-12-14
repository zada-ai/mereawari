<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;

/**
 * @group Ecommerce-Service-Store-Notification
 *
 * Firebase realtime housekeeping for the seller portal's notification feed. Order events
 * (new order, status change, cancellation) publish into the same paths once orders exist.
 */
class EcommerceStoreNotificationService
{
    public function __construct(private readonly Database $database)
    {
    }

    /** Whether store notifications are enabled in settings. */
    public function isEnabled(): bool
    {
        $setting = get_settings('ecommerce_store_notifications_enabled');

        return $setting === null || $setting === '' || (int) $setting === 1;
    }

    /** Remove all Firebase notification entries for a store. */
    public function clearStoreNotifications(int $storeId): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->safeFirebaseWrite(function () use ($storeId) {
            $this->database->getReference('ecommerce-store-notifications/'.$storeId)->remove();
        }, 'ecommerce-store-notifications/'.$storeId);
    }

    /** Remove a single Firebase notification entry for a store. */
    public function clearNotification(int $storeId, string $notificationId): void
    {
        if (! $this->isEnabled() || $notificationId === '') {
            return;
        }

        $this->safeFirebaseWrite(function () use ($storeId, $notificationId) {
            $this->database->getReference('ecommerce-store-notifications/'.$storeId.'/'.$notificationId)->remove();
        }, 'ecommerce-store-notifications/'.$storeId.'/'.$notificationId);
    }

    private function safeFirebaseWrite(callable $callback, string $path): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            Log::warning('Ecommerce store Firebase write failed', [
                'path' => $path,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
