<?php

namespace Modules\Pharmacy\Services;

use App\Jobs\Notifications\SendPushNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Database;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * @group Pharmacy-Service-Store-Notification
 *
 * Push and Firebase realtime notifications for store owners about order events.
 */
class PharmacyStoreNotificationService
{
    public const TOPIC_NEW_ORDER = 'Pharmacy Store New Order';

    public const TOPIC_ORDER_STATUS = 'Pharmacy Store Order Status';

    public const TOPIC_ORDER_CANCELLED = 'Pharmacy Store Order Cancelled';

    public function __construct(
        private readonly Database $database,
        private readonly PharmacyOrderService $orders
    ) {
    }

    /**
     * Whether store notifications are enabled in settings.
     */
    public function isEnabled(): bool
    {
        $setting = get_settings('pharmacy_store_notifications_enabled');

        return $setting === null || $setting === '' || (int) $setting === 1;
    }

    /**
     * Notify the store of a newly placed order awaiting acceptance.
     */
    public function notifyNewOrder(PharmacyOrder $order): void
    {
        if (! $this->isEnabled() || $order->status !== PharmacyOrderStatus::Placed) {
            return;
        }

        $this->safePublish(
            $order,
            'new_order',
            self::TOPIC_NEW_ORDER,
            'New order received',
            'Order #'.$order->order_no.' is waiting for acceptance.',
            $this->ordersListUrl('placed')
        );
    }

    /**
     * Notify the store that an order was cancelled and remove its Firebase snapshot.
     */
    public function notifyCancelled(PharmacyOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $status = $order->status instanceof PharmacyOrderStatus ? $order->status->value : (string) $order->status;

        $this->safePublish(
            $order,
            'order_cancelled',
            self::TOPIC_ORDER_CANCELLED,
            'Order cancelled',
            'Order #'.$order->order_no.' was cancelled.',
            $this->ordersListUrl($status),
            removeOrderSnapshot: true
        );
    }

    /**
     * Notify the store of a non-cancel status update (routes cancels to notifyCancelled).
     */
    public function notifyStatusChange(PharmacyOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $status = $order->status instanceof PharmacyOrderStatus ? $order->status : PharmacyOrderStatus::from($order->status);

        if ($status->isCancelled()) {
            $this->notifyCancelled($order);

            return;
        }

        $this->safePublish(
            $order,
            'status_updated',
            self::TOPIC_ORDER_STATUS,
            'Order updated',
            'Order #'.$order->order_no.' is now '.$status->label().'.',
            $this->ordersListUrl($status->value),
            extraReplacements: ['{status}' => $status->label()]
        );
    }

    /**
     * Push pending/picking order counts to Firebase for the store dashboard.
     */
    public function refreshStoreStats(int $storeId): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $store = PharmacyStore::query()->find($storeId);

        if (! $store) {
            return;
        }

        $stats = $this->orders->dashboardStats($store);

        $this->safeFirebaseWrite(function () use ($storeId, $stats) {
            $this->database->getReference('pharmacy-store-stats/'.$storeId)->set([
                'pending_orders' => $stats['pending_orders'],
                'awaiting_rx_orders' => $stats['awaiting_rx_orders'],
                'dispensing_orders' => $stats['dispensing_orders'],
                'updated_at' => $this->timestampMs(),
            ]);
        }, 'pharmacy-store-stats/'.$storeId);
    }

    /**
     * Remove all Firebase notification entries for a store.
     */
    public function clearStoreNotifications(int $storeId): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->safeFirebaseWrite(function () use ($storeId) {
            $this->database->getReference('pharmacy-store-notifications/'.$storeId)->remove();
        }, 'pharmacy-store-notifications/'.$storeId);
    }

    /**
     * Remove a single Firebase notification entry for a store.
     */
    public function clearNotification(int $storeId, string $notificationId): void
    {
        if (! $this->isEnabled() || $notificationId === '') {
            return;
        }

        $this->safeFirebaseWrite(function () use ($storeId, $notificationId) {
            $this->database->getReference('pharmacy-store-notifications/'.$storeId.'/'.$notificationId)->remove();
        }, 'pharmacy-store-notifications/'.$storeId.'/'.$notificationId);
    }

    private function safePublish(
        PharmacyOrder $order,
        string $type,
        string $topic,
        string $title,
        string $body,
        string $url,
        bool $removeOrderSnapshot = false,
        array $extraReplacements = []
    ): void {
        try {
            $this->publish($order, $type, $topic, $title, $body, $url, $removeOrderSnapshot, $extraReplacements);
        } catch (\Throwable $e) {
            $this->logNotificationFailure($order, $type, $e);
        }
    }

    private function safeFirebaseWrite(callable $callback, string $path): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            Log::warning('Pharmacy store Firebase write failed', [
                'path' => $path,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function logNotificationFailure(PharmacyOrder $order, string $type, \Throwable $e): void
    {
        Log::warning('Pharmacy store notification failed', [
            'order_id' => $order->id,
            'store_id' => $order->pharmacy_store_id,
            'type' => $type,
            'message' => $e->getMessage(),
        ]);
    }

    private function publish(
        PharmacyOrder $order,
        string $type,
        string $topic,
        string $title,
        string $body,
        string $url,
        bool $removeOrderSnapshot = false,
        array $extraReplacements = []
    ): void {
        $storeId = (int) $order->pharmacy_store_id;
        $eventId = Str::uuid()->toString();
        $status = $order->status instanceof PharmacyOrderStatus ? $order->status->value : (string) $order->status;
        $channel = $order->channel?->value ?? (string) $order->channel;

        $this->safeFirebaseWrite(function () use ($storeId, $eventId, $type, $order, $title, $body, $url) {
            $this->database->getReference('pharmacy-store-notifications/'.$storeId.'/'.$eventId)->set([
                'id' => $eventId,
                'type' => $type,
                'order_id' => $order->id,
                'order_no' => $order->order_no,
                'title' => $title,
                'body' => $body,
                'url' => $url,
                'read' => false,
                'placed_at' => $order->created_at?->getTimestampMs() ?? $this->timestampMs(),
                'updated_at' => $this->timestampMs(),
            ]);
        }, 'pharmacy-store-notifications/'.$storeId.'/'.$eventId);

        $orderRef = $this->database->getReference('pharmacy-store-orders/'.$storeId.'/'.$order->id);

        if ($removeOrderSnapshot) {
            $this->safeFirebaseWrite(fn () => $orderRef->remove(), 'pharmacy-store-orders/'.$storeId.'/'.$order->id);
        } else {
            $order->loadMissing('user:id,name,mobile');

            $this->safeFirebaseWrite(function () use ($orderRef, $order, $status, $channel, $type) {
                $orderRef->set([
                    'order_id' => $order->id,
                    'order_no' => $order->order_no,
                    'status' => $status,
                    'status_label' => $order->status instanceof PharmacyOrderStatus
                        ? $order->status->label()
                        : PharmacyOrderStatus::tryFrom($status)?->label() ?? $status,
                    'total_price' => (float) $order->total_price,
                    'channel' => $channel,
                    'event_type' => $type,
                    'placed_at' => $order->created_at?->getTimestampMs() ?? $this->timestampMs(),
                    'customer_name' => $order->user?->name,
                    'customer_mobile' => $order->user?->mobile,
                    'items_count' => $order->items()->count(),
                    'updated_at' => $this->timestampMs(),
                ]);
            }, 'pharmacy-store-orders/'.$storeId.'/'.$order->id);
        }

        $this->refreshStoreStats($storeId);

        try {
            $this->sendPush($order, $topic, $title, $body, [
                'type' => $type,
                'order_id' => $order->id,
                'store_id' => (string) $storeId,
                'vertical' => 'pharmacy',
            ], $extraReplacements);
        } catch (\Throwable $e) {
            Log::warning('Pharmacy store push notification failed', [
                'order_id' => $order->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function sendPush(
        PharmacyOrder $order,
        string $topic,
        string $title,
        string $body,
        array $data,
        array $extraReplacements = []
    ): void {
        $store = PharmacyStore::query()->with('user:id,name,fcm_token,lang')->find($order->pharmacy_store_id);

        if (! $store?->user || empty($store->user->fcm_token)) {
            return;
        }

        $user = $store->user;
        $status = $order->status instanceof PharmacyOrderStatus
            ? $order->status->label()
            : (string) $order->status;

        $notification = DB::table('notification_channels')
            ->where('topics', $topic)
            ->first();

        $pushTitle = $title;
        $pushBody = $body;

        if ($notification) {
            if ((int) $notification->push_notification !== 1) {
                return;
            }

            $userLang = $user->lang ?? 'en';

            $translation = DB::table('notification_channels_translations')
                ->where('notification_channel_id', $notification->id)
                ->where('locale', $userLang)
                ->first();

            if (! $translation) {
                $translation = DB::table('notification_channels_translations')
                    ->where('notification_channel_id', $notification->id)
                    ->where('locale', 'en')
                    ->first();
            }

            $pushTitle = $translation->push_title ?? $notification->push_title ?? $title;
            $pushBody = strip_tags($translation->push_body ?? $notification->push_body ?? $body);
        }

        $replacements = array_merge([
            '{name}' => (string) ($user->name ?? ''),
            '{order_no}' => (string) $order->order_no,
            '{status}' => $status,
        ], $extraReplacements);

        $keys = array_keys($replacements);
        $values = array_values($replacements);

        dispatch(new SendPushNotification(
            $user,
            str_replace($keys, $values, $pushTitle),
            str_replace($keys, $values, $pushBody),
            $data
        ));
    }

    private function ordersListUrl(string $status): string
    {
        return url('/pharmacy-delivery/store/orders?status='.$status);
    }

    private function timestampMs(): int
    {
        return (int) round(microtime(true) * 1000);
    }
}
