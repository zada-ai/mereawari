<?php

namespace Modules\FoodDelivery\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Base\Constants\Taxi\PaymentType;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use App\Models\Payment\PaymentRequest;
use Illuminate\Support\Facades\DB;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodRefundRequest;

/**
 * @group Food-Service-Order-Refund
 *
 * Wallet/card refund calculation and admin approve/decline for cancelled paid orders.
 */
class FoodOrderRefundService
{
    public const CANCELLED_BY_STORE = 'store';

    public const CANCELLED_BY_USER = 'user';

    public const CANCELLED_BY_AUTO = 'auto';

    public const CANCELLED_BY_DRIVER = 'driver';

    public const CANCELLED_BY_ADMIN = 'admin';

    /**
     * Credit wallet or queue a card refund request after cancellation.
     */
    public function processRefund(
        FoodOrder $order,
        string $cancelledBy,
        ?float $feeOverride = null,
        ?float $refundAmountOverride = null
    ): void
    {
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

        if ((int) $order->payment_opt === PaymentType::WALLET) {
            $this->creditWallet($order, $refundAmount);
            $order->update([
                'cancellation_fee' => $calculation['fee'],
                'refund_status' => 'completed',
                'refunded_at' => now(),
            ]);

            return;
        }

        if ((int) $order->payment_opt === PaymentType::CARD) {
            $payment = PaymentRequest::query()
                ->where('food_order_id', $order->id)
                ->where('status', 'S')
                ->latest()
                ->first();

            FoodRefundRequest::query()->firstOrCreate(
                ['food_order_id' => $order->id],
                [
                    'user_id' => $order->user_id,
                    'payment_id' => $payment?->id,
                    'original_amount' => (float) $order->total_price,
                    'cancellation_fee' => $calculation['fee'],
                    'refund_amount' => $refundAmount,
                    'gateway' => $payment?->payment_for === 'food' ? 'online' : null,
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
     * Compute cancellation fee and refund amount for a paid order.
     *
     * @return array{fee: float, refund_amount: float}
     */
    public function calculateRefund(
        FoodOrder $order,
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

        return [
            'fee' => $fee,
            'refund_amount' => $refundAmount,
        ];
    }

    /**
     * Mark a pending card refund as completed after the admin performs a manual PSP refund.
     * Does not call any payment gateway — `psp_reference` is the operator confirmation for card refunds.
     * Wallet refunds are auto-credited elsewhere; `psp_reference` may be null for wallet.
     */
    public function approveRefund(
        FoodRefundRequest $refundRequest,
        int $adminUserId,
        ?string $notes = null,
        ?string $pspReference = null
    ): FoodRefundRequest {
        if ($refundRequest->status !== 'requested') {
            abort(422, 'Only requested refunds can be marked as refunded.');
        }

        $order = $refundRequest->order;
        $isCard = $order && (int) $order->payment_opt === PaymentType::CARD;
        $isWallet = $order && (int) $order->payment_opt === PaymentType::WALLET;

        if ($isCard && blank($pspReference)) {
            abort(422, 'PSP reference is required when marking a card refund as completed (manual PSP).');
        }

        if (! $isWallet && blank($pspReference) && blank($notes)) {
            abort(422, 'Provide a PSP reference (preferred) or admin notes confirming the manual refund.');
        }

        $refundRequest = DB::transaction(function () use ($refundRequest, $adminUserId, $notes, $pspReference) {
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

        if ($refundRequest->order) {
            app(FoodCustomerNotificationService::class)->notifyRefundApproved(
                $refundRequest->order,
                $refundRequest
            );
        }

        return $refundRequest;
    }

    /**
     * Admin decline of a pending card refund request.
     */
    public function declineRefund(FoodRefundRequest $refundRequest, int $adminUserId, ?string $notes = null): FoodRefundRequest
    {
        $refundRequest->update([
            'status' => 'declined',
            'admin_notes' => $notes,
            'processed_by' => $adminUserId,
            'processed_at' => now(),
        ]);

        $refundRequest->order?->update(['refund_status' => 'declined']);

        $refundRequest = $refundRequest->fresh(['order', 'user']);

        if ($refundRequest->order) {
            app(FoodCustomerNotificationService::class)->notifyRefundDeclined(
                $refundRequest->order,
                $refundRequest
            );
        }

        return $refundRequest;
    }

    /** Fee from platform settings (fixed or percent of paid total). */
    private function calculateCancellationFee(float $total): float
    {
        $setting = (float) (get_settings('food_cancellation_fee') ?: 0);
        $type = (int) (get_settings('food_cancellation_fee_type') ?: 0);

        if ($setting <= 0) {
            return 0.0;
        }

        return $type === 1
            ? round($total * ($setting / 100), 2)
            : round($setting, 2);
    }

    /** Credit refund amount to the customer's wallet with history. */
    private function creditWallet(FoodOrder $order, float $amount): void
    {
        $wallet = UserWallet::firstOrCreate(['user_id' => $order->user_id]);
        $wallet->amount_balance += $amount;
        $wallet->amount_added += $amount;
        $wallet->save();

        UserWalletHistory::create([
            'user_id' => $order->user_id,
            'amount' => $amount,
            'transaction_id' => $order->id,
            'remarks' => WalletRemarks::FOOD_ORDER_REFUND,
            'is_credit' => true,
        ]);
    }
}
