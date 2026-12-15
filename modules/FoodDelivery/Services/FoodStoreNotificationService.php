<?php

namespace Modules\FoodDelivery\Services;

use App\Jobs\Notifications\SendPushNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Database;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodStore;

/**
 * @group Food-Service-Store-Notification
 *
 * Push and Firebase realtime notifications for store owners about order events.
 */
class FoodStoreNotificationService
{
    public const TOPIC_NEW_ORDER = 'Food Store New Order';

    public const TOPIC_ORDER_STATUS = 'Food Store Order Status';

    public const TOPIC_ORDER_CANCELLED = 'Food Store Order Cancelled';

    public const TOPIC_NO_DRIVER = 'Food Store No Driver Available';

    /**
     * FoodStoreNotificationService constructor.
     *
     * @param  Database  $database
     * @param  FoodOrderService  $orders
     */
    public function __construct(
        private readonly Database $database,
        private readonly FoodOrderService $orders
    ) {
    }

    /**
     * Whether store notifications are enabled in settings.
     */
    public function isEnabled(): bool
    {
        $setting = get_settings('food_store_notifications_enabled');

        return $setting === null || $setting === '' || (int) $setting === 1;
    }

    /**
     * Notify the store of a newly placed order awaiting acceptance.
     */
    public function notifyNewOrder(FoodOrder $order): void
    {
        if (! $this->isEnabled() || $order->status !== FoodOrderStatus::Placed) {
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
    public function notifyCancelled(FoodOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $status = $order->status instanceof FoodOrderStatus ? $order->status->value : (string) $order->status;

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
    public function notifyStatusChange(FoodOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $status = $order->status instanceof FoodOrderStatus ? $order->status : FoodOrderStatus::from($order->status);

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
     * Alert the store that automatic driver search exhausted and the order is on hold.
     */
    public function notifyNoDriverAvailable(FoodOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $status = $order->status instanceof FoodOrderStatus ? $order->status->value : (string) $order->status;

        $this->safePublish(
            $order,
            'no_driver_available',
            self::TOPIC_NO_DRIVER,
            'No delivery partner available',
            'No delivery partner found for order #'.$order->order_no.'. The order is still ready; please wait or contact support.',
            $this->ordersListUrl($status)
        );
    }

    /**
     * Push pending/preparing order counts to Firebase for the store dashboard.
     */
    public function refreshStoreStats(int $storeId): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $store = FoodStore::query()->find($storeId);

        if (! $store) {
            return;
        }

        $stats = $this->orders->dashboardStats($store);

        $this->safeFirebaseWrite(function () use ($storeId, $stats) {
            $this->database->getReference('food-store-stats/'.$storeId)->set([
                'pending_orders' => $stats['pending_orders'],
                'preparing_orders' => $stats['preparing_orders'],
                'updated_at' => $this->timestampMs(),
            ]);
        }, 'food-store-stats/'.$storeId);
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
            $this->database->getReference('food-store-notifications/'.$storeId)->remove();
        }, 'food-store-notifications/'.$storeId);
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
            $this->database->getReference('food-store-notifications/'.$storeId.'/'.$notificationId)->remove();
        }, 'food-store-notifications/'.$storeId.'/'.$notificationId);
    }

    private function safePublish(
        FoodOrder $order,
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
            Log::warning('Food store Firebase write failed', [
                'path' => $path,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function logNotificationFailure(FoodOrder $order, string $type, \Throwable $e): void
    {
        Log::warning('Food store notification failed', [
            'order_id' => $order->id,
            'store_id' => $order->food_store_id,
            'type' => $type,
            'message' => $e->getMessage(),
        ]);
    }

    private function publish(
        FoodOrder $order,
        string $type,
        string $topic,
        string $title,
        string $body,
        string $url,
        bool $removeOrderSnapshot = false,
        array $extraReplacements = []
    ): void {
        $storeId = (int) $order->food_store_id;
        $eventId = Str::uuid()->toString();
        $status = $order->status instanceof FoodOrderStatus ? $order->status->value : (string) $order->status;
        $channel = $order->order_channel?->value ?? (string) $order->order_channel;

        $this->safeFirebaseWrite(function () use ($storeId, $eventId, $type, $order, $title, $body, $url) {
            $this->database->getReference('food-store-notifications/'.$storeId.'/'.$eventId)->set([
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
        }, 'food-store-notifications/'.$storeId.'/'.$eventId);

        $orderRef = $this->database->getReference('food-store-orders/'.$storeId.'/'.$order->id);

        if ($removeOrderSnapshot) {
            $this->safeFirebaseWrite(fn () => $orderRef->remove(), 'food-store-orders/'.$storeId.'/'.$order->id);
        } else {
            $order->loadMissing('user:id,name,mobile');

            $this->safeFirebaseWrite(function () use ($orderRef, $order, $status, $channel, $type) {
                $orderRef->set([
                    'order_id' => $order->id,
                    'order_no' => $order->order_no,
                    'status' => $status,
                    'status_label' => $order->status instanceof FoodOrderStatus
                        ? $order->status->label()
                        : FoodOrderStatus::tryFrom($status)?->label() ?? $status,
                    'total_price' => (float) $order->total_price,
                    'channel' => $channel,
                    'event_type' => $type,
                    'placed_at' => $order->created_at?->getTimestampMs() ?? $this->timestampMs(),
                    'customer_name' => $order->customer_name ?: $order->user?->name,
                    'customer_mobile' => $order->customer_mobile ?: $order->user?->mobile,
                    'items_count' => $order->items()->count(),
                    'updated_at' => $this->timestampMs(),
                ]);
            }, 'food-store-orders/'.$storeId.'/'.$order->id);
        }

        $this->refreshStoreStats($storeId);

        try {
            $this->sendPush($order, $topic, $title, $body, [
                'type' => $type,
                'order_id' => $order->id,
                'store_id' => (string) $storeId,
                'vertical' => 'food',
            ], $extraReplacements);
        } catch (\Throwable $e) {
            Log::warning('Food store push notification failed', [
                'order_id' => $order->id,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function sendPush(
        FoodOrder $order,
        string $topic,
        string $title,
        string $body,
        array $data,
        array $extraReplacements = []
    ): void {
        $store = FoodStore::query()->with('user:id,name,fcm_token,lang')->find($order->food_store_id);

        if (! $store?->user || empty($store->user->fcm_token)) {
            return;
        }

        $user = $store->user;
        $status = $order->status instanceof FoodOrderStatus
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
        return url('/food-delivery/store/orders?status='.$status);
    }

    private function timestampMs(): int
    {
        return (int) round(microtime(true) * 1000);
    }
}
