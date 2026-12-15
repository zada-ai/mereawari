<?php

namespace Modules\Pharmacy\Services;

use App\Models\Payment\PaymentRequest;
use Illuminate\Support\Facades\Log;
use Kreait\Firebase\Contract\Database;
use Modules\Pharmacy\Enums\PharmacyOrderStatus;
use Modules\Pharmacy\Models\PharmacyOrder;

/**
 * @group Pharmacy-Service-Payment-Settlement
 *
 * Mark pending pharmacy orders paid after gateway success (API).
 */
class PharmacyPaymentSettlementService
{
    /**
     * Settle a successful PaymentRequest onto its pharmacy order (idempotent if already paid).
     */
    public function settle(PaymentRequest $payment, Database $database): PaymentRequest
    {
        $order = PharmacyOrder::query()->find($payment->pharmacy_order_id);

        if (! $order || $order->is_paid) {
            return $payment;
        }

        // Late gateway webhooks must never revive cancelled / terminal orders.
        if ($order->status !== PharmacyOrderStatus::PendingPayment) {
            Log::warning('Pharmacy payment settle skipped: order not awaiting payment', [
                'payment_id' => $payment->id,
                'pharmacy_order_id' => $order->id,
                'status' => $order->status?->value,
            ]);

            return $payment;
        }

        $order->update([
            'is_paid' => true,
            'status' => PharmacyOrderStatus::Placed,
        ]);

        $order = $order->fresh(['user', 'items.product', 'store']);
        $order = app(PharmacyPrescriptionService::class)->holdIfPrescriptionRequired($order);

        if ($order->status !== PharmacyOrderStatus::Placed) {
            return $payment;
        }

        app(PharmacyStoreNotificationService::class)->notifyNewOrder($order);

        // Auto-accept when configured.
        if ($order->store && (bool) ($order->store->auto_accept_orders ?? false)) {
            try {
                app(PharmacyOrderService::class)->accept($order->store, (string) $order->id);
            } catch (\Throwable $e) {
                Log::warning('Pharmacy auto-accept after payment failed', [
                    'order_id' => $order->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $payment;
    }
}
