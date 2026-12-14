<?php

namespace Modules\Pharmacy\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\PaymentRequest;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use Illuminate\Support\Facades\DB;
use Modules\Pharmacy\Enums\PharmacyPaymentMethod;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyRefundRequest;

/**
 * @group Pharmacy-Service-Order-Refund
 *
 * Wallet/online-gateway refund calculation and admin approve/decline for cancelled
 * paid orders. Wallet refunds are credited immediately; online-gateway refunds need
 * a human to actually move the money via the PSP, so they're queued as 'requested'.
 */
class PharmacyOrderRefundService
{
    public const CANCELLED_BY_STORE = 'store';

    public const CANCELLED_BY_USER = 'user';

    public const CANCELLED_BY_AUTO = 'auto';

    public const CANCELLED_BY_DRIVER = 'driver';

    public const CANCELLED_BY_ADMIN = 'admin';

    public function processRefund(
        PharmacyOrder $order,
        string $cancelledBy,
        ?float $feeOverride = null,
        ?float $refundAmountOverride = null
    ): void {
        if (! $order->is_paid || ($order->refund_status ?? 'none') === 'completed') {
            return;
        }

        $calculation = $this->calculateRefund($order, $cancelledBy, $feeOverride, $refundAmountOverride);
        $refundAmount = $calculation['refund_amount'];

        if ($refundAmount <= 0) {
            $order->update([
                'cancellation_fee' => $calculation['fee'],
                'refund_status' => 'completed',
                'refunded_at' => now(),
            ]);

            return;
        }

        if ($order->payment_method === PharmacyPaymentMethod::Wallet) {
            $this->creditWallet($order, $refundAmount);

            $order->update([
                'cancellation_fee' => $calculation['fee'],
                'refund_status' => 'completed',
                'refunded_at' => now(),
            ]);

            PharmacyRefundRequest::create([
                'pharmacy_order_id' => $order->id,
                'user_id' => $order->user_id,
                'original_amount' => (float) $order->total_price,
                'cancellation_fee' => $calculation['fee'],
                'refund_amount' => $refundAmount,
                'gateway' => 'wallet',
                'status' => 'completed',
                'cancelled_by' => $cancelledBy,
                'processed_at' => now(),
            ]);

            return;
        }

        if ($order->payment_method === PharmacyPaymentMethod::Online) {
            $payment = PaymentRequest::query()
                ->where('pharmacy_order_id', $order->id)
                ->where('status', 'S')
                ->latest()
                ->first();

            PharmacyRefundRequest::query()->firstOrCreate(
                ['pharmacy_order_id' => $order->id],
                [
                    'user_id' => $order->user_id,
                    'payment_id' => $payment?->id,
                    'original_amount' => (float) $order->total_price,
                    'cancellation_fee' => $calculation['fee'],
                    'refund_amount' => $refundAmount,
                    'gateway' => $payment?->payment_for === 'pharmacy' ? 'online' : null,
                    'status' => 'requested',
                    'cancelled_by' => $cancelledBy,
                ]
            );

            $order->update([
                'cancellation_fee' => $calculation['fee'],
                'refund_status' => 'pending',
            ]);
        }
    }

    /**
     * @return array{fee: float, refund_amount: float}
     */
    public function calculateRefund(
        PharmacyOrder $order,
        string $cancelledBy,
        ?float $feeOverride = null,
        ?float $refundAmountOverride = null
    ): array {
        $paidAmount = (float) $order->total_price;
        $fee = 0.0;

        if ($feeOverride !== null) {
            $fee = max(0, round($feeOverride, 2));
        } elseif ($cancelledBy === self::CANCELLED_BY_USER) {
            $fee = $this->calculateCancellationFee($paidAmount);
        }

        $refundAmount = $refundAmountOverride !== null
            ? max(0, round($refundAmountOverride, 2))
            : max(0, round($paidAmount - $fee, 2));

        return ['fee' => $fee, 'refund_amount' => $refundAmount];
    }

    /**
     * Mark a pending online-gateway refund as completed after the admin performs a
     * manual PSP refund. Does not call any payment gateway — `psp_reference` is the
     * operator's confirmation reference.
     */
    public function approveRefund(
        PharmacyRefundRequest $refundRequest,
        int $adminUserId,
        ?string $notes = null,
        ?string $pspReference = null
    ): PharmacyRefundRequest {
        if ($refundRequest->status !== 'requested') {
            abort(422, 'Only requested refunds can be marked as refunded.');
        }

        $order = $refundRequest->order;
        $isOnline = $order && $order->payment_method === PharmacyPaymentMethod::Online;

        if ($isOnline && blank($pspReference)) {
            abort(422, 'PSP reference is required when marking an online-gateway refund as completed (manual PSP).');
        }

        return DB::transaction(function () use ($refundRequest, $adminUserId, $notes, $pspReference) {
            $refundRequest->update([
                'status' => 'completed',
                'admin_notes' => $notes,
                'psp_reference' => $pspReference,
                'processed_by' => $adminUserId,
                'processed_at' => now(),
            ]);

            $refundRequest->order?->update([
                'refund_status' => 'completed',
                'refunded_at' => now(),
            ]);

            return $refundRequest->fresh(['order', 'user']);
        });
    }

    /**
     * Admin decline of a pending online-gateway refund request.
     */
    public function declineRefund(PharmacyRefundRequest $refundRequest, int $adminUserId, ?string $notes = null): PharmacyRefundRequest
    {
        $refundRequest->update([
            'status' => 'declined',
            'admin_notes' => $notes,
            'processed_by' => $adminUserId,
            'processed_at' => now(),
        ]);

        $refundRequest->order?->update(['refund_status' => 'declined']);

        return $refundRequest->fresh(['order', 'user']);
    }

    private function calculateCancellationFee(float $total): float
    {
        $setting = (float) (get_settings('pharmacy_cancellation_fee') ?: 0);
        $type = (int) (get_settings('pharmacy_cancellation_fee_type') ?: 0);

        if ($setting <= 0) {
            return 0.0;
        }

        return $type === 1
            ? round($total * ($setting / 100), 2)
            : round($setting, 2);
    }

    private function creditWallet(PharmacyOrder $order, float $amount): void
    {
        $wallet = UserWallet::firstOrCreate(['user_id' => $order->user_id]);
        $wallet->amount_balance += $amount;
        $wallet->amount_added += $amount;
        $wallet->save();

        UserWalletHistory::create([
            'user_id' => $order->user_id,
            'amount' => $amount,
            'transaction_id' => $order->id,
            'remarks' => WalletRemarks::PHARMACY_ORDER_REFUND,
            'is_credit' => true,
        ]);
    }
}
