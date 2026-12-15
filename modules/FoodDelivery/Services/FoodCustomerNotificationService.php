<?php

namespace Modules\FoodDelivery\Services;

use App\Jobs\Notifications\SendPushNotification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodRefundRequest;

/**
 * @group Food-Service-Customer-Notification
 *
 * Push notifications to customers for order, payment, rating, and refund events.
 */
class FoodCustomerNotificationService
{
    public const TOPIC_ORDER_PLACED = 'Food Customer Order Placed';

    public const TOPIC_PENDING_PAYMENT = 'Food Customer Pending Payment';

    public const TOPIC_PAYMENT_FAILED = 'Food Customer Payment Failed';

    public const TOPIC_ORDER_STATUS = 'Food Customer Order Status';

    public const TOPIC_ORDER_CANCELLED = 'Food Customer Order Cancelled';

    public const TOPIC_RATING_RECEIVED = 'Food Customer Rating Received';

    public const TOPIC_REFUND_APPROVED = 'Food Customer Refund Approved';

    public const TOPIC_REFUND_DECLINED = 'Food Customer Refund Declined';

    public const TOPIC_FINDING_DRIVER = 'Food Customer Finding Driver';

    public const TOPIC_DRIVER_SEARCH_EXHAUSTED = 'Food Customer Driver Search Exhausted';

    /**
     * Whether customer notifications are enabled in settings.
     */
    public function isEnabled(): bool
    {
        $setting = get_settings('food_customer_notifications_enabled');

        return $setting === null || $setting === '' || (int) $setting === 1;
    }

    /**
     * Notify the customer that their order was placed successfully.
     */
    public function notifyOrderPlaced(FoodOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->safeSend(
            $order,
            self::TOPIC_ORDER_PLACED,
            'Order placed',
            'Order #'.$order->order_no.' has been placed successfully.'
        );
    }

    /**
     * Remind the customer to complete payment for a pending order.
     */
    public function notifyPendingPayment(FoodOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->safeSend(
            $order,
            self::TOPIC_PENDING_PAYMENT,
            'Complete payment',
            'Order #'.$order->order_no.' is waiting for payment.'
        );
    }

    /**
     * Notify the customer that payment failed or timed out.
     */
    public function notifyPaymentFailed(FoodOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->safeSend(
            $order,
            self::TOPIC_PAYMENT_FAILED,
            'Payment failed',
            'Payment for order #'.$order->order_no.' failed or timed out. You can pay again or cancel the order.'
        );
    }

    /**
     * Notify the customer that their driver has arrived at the restaurant.
     */
    public function notifyDriverArrived(FoodOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->safeSend(
            $order,
            self::TOPIC_ORDER_STATUS,
            'Driver arrived',
            'Your driver has arrived at the restaurant for order #'.$order->order_no.'.'
        );
    }

    /**
     * Soft nudge while automatic driver search continues after a no-driver timeout.
     */
    public function notifyFindingDriver(FoodOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->safeSend(
            $order,
            self::TOPIC_FINDING_DRIVER,
            'Finding a delivery partner',
            'Still finding a delivery partner for order #'.$order->order_no.'.'
        );
    }

    /**
     * Final soft message when automatic driver search is exhausted (order stays active on hold).
     */
    public function notifyDriverSearchExhausted(FoodOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->safeSend(
            $order,
            self::TOPIC_DRIVER_SEARCH_EXHAUSTED,
            'Still working on your delivery',
            'Having trouble finding a delivery partner for order #'.$order->order_no.'. Your order is still active; we are on it.'
        );
    }

    /**
     * Notify the customer of a status update (routes cancels to notifyCancelled).
     */
    public function notifyStatusChange(FoodOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $status = $order->status instanceof FoodOrderStatus
            ? $order->status
            : FoodOrderStatus::from($order->status);

        if ($status->isCancelled()) {
            $this->notifyCancelled($order);

            return;
        }

        $this->safeSend(
            $order,
            self::TOPIC_ORDER_STATUS,
            'Order updated',
            'Order #'.$order->order_no.' is now '.$status->label().'.',
            ['{status}' => $status->label()]
        );
    }

    /**
     * Notify the customer that their order was cancelled.
     */
    public function notifyCancelled(FoodOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->safeSend(
            $order,
            self::TOPIC_ORDER_CANCELLED,
            'Order cancelled',
            'Order #'.$order->order_no.' was cancelled.'
        );
    }

    /**
     * Thank the customer after their order rating is recorded.
     */
    public function notifyRatingReceived(FoodOrder $order): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->safeSend(
            $order,
            self::TOPIC_RATING_RECEIVED,
            'Thanks for your feedback',
            'Your rating for order #'.$order->order_no.' has been recorded.'
        );
    }

    /**
     * Notify the customer that a refund was approved (includes amount).
     */
    public function notifyRefundApproved(FoodOrder $order, ?FoodRefundRequest $refundRequest = null): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $amount = $refundRequest?->refund_amount
            ?? max(0, round((float) $order->total_price - (float) ($order->cancellation_fee ?? 0), 2));

        $this->safeSend(
            $order,
            self::TOPIC_REFUND_APPROVED,
            'Refund approved',
            'Your refund for order #'.$order->order_no.' has been approved. Amount: '.$amount,
            ['{refund_amount}' => (string) $amount]
        );
    }

    /**
     * Notify the customer that a refund request was declined.
     */
    public function notifyRefundDeclined(FoodOrder $order, ?FoodRefundRequest $refundRequest = null): void
    {
        if (! $this->isEnabled()) {
            return;
        }

        $this->safeSend(
            $order,
            self::TOPIC_REFUND_DECLINED,
            'Refund declined',
            'Your refund request for order #'.$order->order_no.' was declined. Contact support if you need help.'
        );
    }

    private function safeSend(
        FoodOrder $order,
        string $topic,
        string $title,
        string $body,
        array $extraReplacements = []
    ): void {
        try {
            $this->sendPush($order, $topic, $title, $body, $extraReplacements);
        } catch (\Throwable $e) {
            Log::warning('Food customer push notification failed', [
                'order_id' => $order->id,
                'topic' => $topic,
                'message' => $e->getMessage(),
            ]);
        }
    }

    private function sendPush(
        FoodOrder $order,
        string $topic,
        string $title,
        string $body,
        array $extraReplacements = []
    ): void {
        $user = $order->relationLoaded('user')
            ? $order->user
            : User::query()->find($order->user_id);

        if (! $user || empty($user->fcm_token)) {
            return;
        }

        $status = $order->status instanceof FoodOrderStatus
            ? $order->status->value
            : (string) $order->status;

        $resolved = $this->resolvePushCopy($user, $topic, $title, $body, array_merge([
            '{name}' => (string) ($user->name ?? ''),
            '{order_no}' => (string) $order->order_no,
            '{status}' => $status,
        ], $extraReplacements));

        if ($resolved === null) {
            return;
        }

        dispatch(new SendPushNotification($user, $resolved['title'], $resolved['body'], [
            'push_type' => 'food_order',
            'food_order_id' => (string) $order->id,
            'order_id' => (string) $order->id,
            'status' => $status,
            'order_no' => (string) $order->order_no,
            'topic' => $topic,
        ]));
    }

    /**
     * @return array{title: string, body: string}|null Null when channel exists but push is disabled.
     */
    private function resolvePushCopy(
        User $user,
        string $topic,
        string $fallbackTitle,
        string $fallbackBody,
        array $replacements
    ): ?array {
        $notification = DB::table('notification_channels')
            ->where('topics', $topic)
            ->first();

        $title = $fallbackTitle;
        $body = $fallbackBody;

        if ($notification) {
            if ((int) $notification->push_notification !== 1) {
                return null;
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

            $title = $translation->push_title ?? $notification->push_title ?? $fallbackTitle;
            $body = strip_tags($translation->push_body ?? $notification->push_body ?? $fallbackBody);
        }

        $keys = array_keys($replacements);
        $values = array_values($replacements);

        return [
            'title' => str_replace($keys, $values, $title),
            'body' => str_replace($keys, $values, $body),
        ];
    }
}
