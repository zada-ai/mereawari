<?php

namespace Modules\Grocery\Services;

use App\Models\Payment\PaymentRequest;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;
use Modules\Grocery\Enums\GroceryOrderStatus;
use Modules\Grocery\Models\GroceryOrder;

/**
 * @group Grocery-Service-Payment-Settlement
 *
 * Mark pending grocery orders paid after gateway success (API).
 */
class GroceryPaymentSettlementService
{
    /**
     * Settle a successful PaymentRequest onto its grocery order (idempotent if already paid).
     */
    public function settle(PaymentRequest $payment, Database $database): PaymentRequest
    {
        $order = GroceryOrder::query()->find($payment->grocery_order_id);

        if (! $order || $order->is_paid) {
            return $payment;
        }

        // Late gateway webhooks must never revive cancelled / terminal orders.
        if ($order->status !== GroceryOrderStatus::PendingPayment) {
            Log::warning('Grocery payment settle skipped: order not awaiting payment', [
                'payment_id' => $payment->id,
                'grocery_order_id' => $order->id,
                'status' => $order->status?->value,
            ]);

            return $payment;
        }

        $order->update([
            'is_paid' => true,
            'status' => GroceryOrderStatus::Placed,
        ]);

        $order = $order->fresh(['user', 'items', 'store']);
        app(GroceryStoreNotificationService::class)->notifyNewOrder($order);

        // Auto-accept when configured.
        if ($order->store && (bool) ($order->store->auto_accept_orders ?? false)) {
            try {
                app(GroceryOrderService::class)->accept($order->store, (string) $order->id);
            } catch (\Throwable $e) {
                Log::warning('Grocery auto-accept after payment failed', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $payment;
    }
}
