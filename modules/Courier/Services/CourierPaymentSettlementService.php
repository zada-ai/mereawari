<?php

namespace Modules\Courier\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\PaymentRequest;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Service-Payment-Settlement
 *
 * Puts a verified gateway payment onto its courier job: the job is marked paid and, only now, offered to drivers.
 *
 *  - Safe to call twice (browser return + gateway webhook): a paid job is left alone.
 *  - A payment that arrives for a job that is no longer waiting (cancelled, expired because it was not paid in
 *    time) never revives it; the customer's money goes to their wallet instead, so nothing is lost.
 */
class CourierPaymentSettlementService
{
    public function __construct(private readonly CourierOrderService $orders)
    {
    }

    public function settle(PaymentRequest $payment, $database = null): PaymentRequest
    {
        $outcome = DB::transaction(function () use ($payment) {
            $order = CourierOrder::query()->whereKey($payment->courier_order_id)->lockForUpdate()->first();

            if (! $order || $order->is_paid) {
                return null; // nothing to do, or already settled
            }

            if ($order->status !== CourierOrderStatus::PendingPayment->value) {
                $this->creditWallet($order, $payment);

                return null;
            }

            return $order;
        });

        // Outside the lock: offering the job to drivers and telling the customer are slow and must not hold it.
        if ($outcome) {
            $this->orders->releaseAfterPayment($outcome, (string) $payment->id);
        }

        return $payment;
    }

    /** The job ended while the customer was paying: hand the money back as wallet credit. */
    private function creditWallet(CourierOrder $order, PaymentRequest $payment): void
    {
        $amount = round((float) ($payment->amount_paid ?: $payment->amount), 2);
        if ($amount <= 0 || ! $order->user_id) {
            return;
        }

        $already = UserWalletHistory::query()
            ->where('user_id', $order->user_id)->where('transaction_id', $payment->id)
            ->where('remarks', WalletRemarks::COURIER_ONLINE_PAYMENT_REFUND)->exists();
        if ($already) {
            return;
        }

        $wallet = UserWallet::query()->firstOrCreate(['user_id' => $order->user_id]);
        $wallet->amount_balance = round((float) $wallet->amount_balance + $amount, 2);
        $wallet->amount_added = round((float) $wallet->amount_added + $amount, 2);
        $wallet->save();

        UserWalletHistory::query()->create([
            'user_id' => $order->user_id,
            'amount' => $amount,
            'transaction_id' => $payment->id,
            'remarks' => WalletRemarks::COURIER_ONLINE_PAYMENT_REFUND,
            'is_credit' => true,
        ]);

        Log::warning('Courier online payment arrived for a job that is no longer waiting; credited to wallet', [
            'order_id' => $order->id, 'status' => $order->status, 'payment_id' => $payment->id, 'amount' => $amount,
        ]);
    }
}
