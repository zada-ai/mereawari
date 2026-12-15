<?php

namespace Modules\FoodDelivery\Services;

use App\Models\Payment\PaymentRequest;
use App\Models\Request\Request;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;
use Modules\FoodDelivery\Enums\FoodOrderStatus;
use Modules\FoodDelivery\Models\FoodOrder;

/**
 * @group Food-Service-Payment-Settlement
 *
 * Mark pending food orders paid after gateway success and notify store/customer (API).
 */
class FoodPaymentSettlementService
{
    /**
     * Settle a successful PaymentRequest onto its food order (idempotent if already paid).
     */
    public function settle(PaymentRequest $payment, Database $database): PaymentRequest
    {
        $order = FoodOrder::query()->find($payment->food_order_id);

        if (! $order || $order->is_paid) {
            return $payment;
        }

        // Late gateway webhooks must never revive cancelled / terminal orders.
        if ($order->status !== FoodOrderStatus::PendingPayment) {
            Log::warning('Food payment settle skipped: order not awaiting payment', [
                'payment_id' => $payment->id,
                'food_order_id' => $order->id,
                'status' => $order->status?->value,
            ]);

            return $payment;
        }

        $order->update([
            'is_paid' => true,
            'status' => FoodOrderStatus::Placed,
            'payment_opt' => 0,
        ]);

        $order = $order->fresh(['user', 'items', 'store']);

        // Keep the delivery request in sync so the driver app does not wait on a paid order.
        if ($order->request_id) {
            try {
                Request::query()->where('id', $order->request_id)->update(['is_paid' => true]);
                $database->getReference('requests/'.$order->request_id)->update(['is_paid' => 1]);
            } catch (\Throwable $e) {
                Log::warning('Food payment sync to delivery request failed', [
                    'order_id' => $order->id,
                    'request_id' => $order->request_id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Auto-accept when configured.
        if ($order->store && (bool) ($order->store->auto_accept_orders ?? false)) {
            try {
                app(FoodOrderService::class)->accept($order->store, (string) $order->id);
                $order = $order->fresh(['user', 'items', 'store']);
            } catch (\Throwable $e) {
                Log::warning('Food auto-accept after payment failed', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
                app(FoodStoreNotificationService::class)->notifyNewOrder($order);
            }
        } else {
            app(FoodStoreNotificationService::class)->notifyNewOrder($order);
        }

        app(FoodCustomerNotificationService::class)->notifyOrderPlaced($order);

        return $payment;
    }
}
