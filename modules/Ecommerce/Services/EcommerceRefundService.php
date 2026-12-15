<?php

namespace Modules\Ecommerce\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\PaymentRequest;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ecommerce\Enums\EcommercePaymentMethod;
use Modules\Ecommerce\Models\EcommerceOrder;
use Modules\Ecommerce\Models\EcommerceRefundRequest;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-Refund
 *
 * Returns a failed sub-order's money to the customer, by how they paid:
 *   - wallet: credited to the wallet immediately;
 *   - online (gateway): queued as an `ecommerce_refund_requests` row. Nothing moves until an admin refunds
 *     through the payment provider and records it ({@see complete()}); the customer sees it as pending;
 *   - cash: nothing was collected, nothing to return.
 * Idempotent: a wallet refund is `total - refunded_amount`; a gateway refund has a unique `reference`, so
 * calling twice never refunds twice. Must run inside the caller's transaction with the sub-order row locked.
 */
class EcommerceRefundService
{
    /**
     * Return a failed share's money. [$amount] null = everything this share cost; a smaller amount is a partial
     * refund (a failed delivery keeps the forward shipping for the platform). A partial refund is applied once:
     * it only runs while nothing has been refunded for the share yet, and a gateway refund has its own reference.
     *
     * @return float the amount credited to the wallet right now (0 for gateway refunds, which are only queued)
     */
    public function refundSubOrder(EcommerceSubOrder $sub, EcommerceOrder $order, string $cancelledBy = 'system', ?string $reason = null, ?float $amount = null): float
    {
        if (! $order->is_paid) {
            return 0.0;
        }

        $partial = $amount !== null && round($amount, 2) < round((float) $sub->total, 2);
        $amount = $amount === null ? (float) $sub->total : min($amount, (float) $sub->total);

        return match ($order->payment_method) {
            EcommercePaymentMethod::Wallet->value => $this->refundToWallet($sub, $order, $partial ? $amount : null),
            EcommercePaymentMethod::Online->value => $this->queueGatewayRefund($order, $sub, $amount, $partial ? 'delivery:'.$sub->id : 'sub:'.$sub->id, $cancelledBy, $reason),
            default => 0.0,
        };
    }

    /**
     * Pay a customer for returned goods: always to the wallet (cash, wallet and online-paid orders alike; the platform
     * holds the money in every case). The caller guarantees "once" by its own state guard under the return's row lock.
     * Must run inside that transaction.
     */
    public function refundReturn(EcommerceOrder $order, EcommerceSubOrder $sub, float $amount): float
    {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            return 0.0;
        }

        $wallet = UserWallet::query()->firstOrCreate(['user_id' => $order->user_id]);
        $wallet = UserWallet::query()->whereKey($wallet->getKey())->lockForUpdate()->first();
        $wallet->amount_balance = round((float) $wallet->amount_balance + $amount, 2);
        $wallet->amount_added = round((float) $wallet->amount_added + $amount, 2);
        $wallet->save();

        UserWalletHistory::query()->create([
            'user_id' => $order->user_id,
            'amount' => $amount,
            'transaction_id' => $order->id,
            'remarks' => WalletRemarks::ECOMMERCE_RETURN_REFUND,
            'is_credit' => true,
        ]);

        EcommerceSubOrder::query()->whereKey($sub->id)->increment('refunded_amount', $amount);
        EcommerceOrder::query()->whereKey($order->id)->increment('refunded_total', $amount);

        return $amount;
    }

    /**
     * A gateway payment that reached us for money we cannot keep (the order was cancelled or expired while
     * the customer was paying, or they paid for sellers they had meanwhile cancelled). Queued for an admin.
     */
    public function queueExcessPayment(EcommerceOrder $order, PaymentRequest $payment, float $amount, string $reason): float
    {
        return $this->queueGatewayRefund($order, null, $amount, 'excess:'.$payment->getKey(), 'system', $reason, $payment);
    }

    /** Admin has refunded through the payment provider: record it, credit the books, tell the customer. */
    public function complete(EcommerceRefundRequest $refund, int $adminId, ?string $pspReference, ?string $notes = null): EcommerceRefundRequest
    {
        if (blank($pspReference)) {
            abort(422, 'The payment provider reference is required to mark a gateway refund as completed.');
        }

        $done = DB::transaction(function () use ($refund, $adminId, $pspReference, $notes) {
            $locked = EcommerceRefundRequest::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== EcommerceRefundRequest::REQUESTED) {
                abort(422, 'Only requested refunds can be marked as refunded.');
            }

            $locked->update([
                'status' => EcommerceRefundRequest::COMPLETED,
                'psp_reference' => $pspReference,
                'admin_notes' => $notes,
                'processed_by' => $adminId,
                'processed_at' => now(),
            ]);

            if ($locked->ecommerce_sub_order_id) {
                EcommerceSubOrder::query()->whereKey($locked->ecommerce_sub_order_id)->increment('refunded_amount', $locked->refund_amount);
            }
            EcommerceOrder::query()->whereKey($locked->ecommerce_order_id)->increment('refunded_total', $locked->refund_amount);

            return $locked->fresh();
        });

        DB::afterCommit(fn () => app(EcommerceOrderNotifier::class)->handleRefund($done));

        return $done;
    }

    public function decline(EcommerceRefundRequest $refund, int $adminId, ?string $notes = null): EcommerceRefundRequest
    {
        $done = DB::transaction(function () use ($refund, $adminId, $notes) {
            $locked = EcommerceRefundRequest::query()->whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== EcommerceRefundRequest::REQUESTED) {
                abort(422, 'Only requested refunds can be declined.');
            }
            $locked->update(['status' => EcommerceRefundRequest::DECLINED, 'admin_notes' => $notes, 'processed_by' => $adminId, 'processed_at' => now()]);

            return $locked->fresh();
        });

        DB::afterCommit(fn () => app(EcommerceOrderNotifier::class)->handleRefund($done));

        return $done;
    }

    // ------------------------------------------------------------ internals

    private function refundToWallet(EcommerceSubOrder $sub, EcommerceOrder $order, ?float $partial = null): float
    {
        if ($partial !== null) {
            // Applied once: a share that already got money back is never topped up by a repeat call.
            $amount = (float) $sub->refunded_amount > 0 ? 0.0 : round($partial, 2);
        } else {
            $amount = round((float) $sub->total - (float) $sub->refunded_amount, 2);
        }
        if ($amount <= 0) {
            return 0.0;
        }

        $wallet = UserWallet::query()->firstOrCreate(['user_id' => $order->user_id]);
        $wallet = UserWallet::query()->whereKey($wallet->getKey())->lockForUpdate()->first();
        $wallet->amount_balance = round((float) $wallet->amount_balance + $amount, 2);
        $wallet->amount_added = round((float) $wallet->amount_added + $amount, 2);
        $wallet->save();

        UserWalletHistory::query()->create([
            'user_id' => $order->user_id,
            'amount' => $amount,
            'transaction_id' => $order->id,
            'remarks' => WalletRemarks::ECOMMERCE_ORDER_REFUND,
            'is_credit' => true,
        ]);

        $sub->refunded_amount = round((float) $sub->refunded_amount + $amount, 2);
        $sub->save();
        EcommerceOrder::query()->whereKey($order->id)->increment('refunded_total', $amount);

        return $amount;
    }

    private function queueGatewayRefund(
        EcommerceOrder $order,
        ?EcommerceSubOrder $sub,
        float $amount,
        string $reference,
        string $cancelledBy,
        ?string $reason,
        ?PaymentRequest $payment = null,
    ): float {
        $amount = round($amount, 2);
        if ($amount <= 0) {
            return 0.0;
        }

        $payment ??= $this->settledPayment($order);

        EcommerceRefundRequest::query()->firstOrCreate(
            ['reference' => $reference],
            [
                'ecommerce_order_id' => $order->id,
                'ecommerce_sub_order_id' => $sub?->id,
                'user_id' => $order->user_id,
                'payment_id' => $payment?->getKey() !== null ? (string) $payment->getKey() : null,
                'original_amount' => round((float) ($sub?->total ?? $order->grand_total), 2),
                'refund_amount' => $amount,
                'gateway' => 'online',
                'status' => EcommerceRefundRequest::REQUESTED,
                'cancelled_by' => $cancelledBy,
                'reason' => $reason ? mb_substr($reason, 0, 255) : null,
            ]
        );

        return 0.0;
    }

    private function settledPayment(EcommerceOrder $order): ?PaymentRequest
    {
        if (! Schema::hasTable('payments') || ! Schema::hasColumn('payments', 'ecommerce_order_id')) {
            return null;
        }

        return PaymentRequest::query()->where('ecommerce_order_id', $order->id)->where('status', 'S')->latest()->first();
    }
}
