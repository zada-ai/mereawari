<?php

namespace Modules\FoodDelivery\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\FoodDelivery\Models\FoodCancellationFeeDue;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodOrderCancellation;

/**
 * @group Food-Service-Cancellation-Fee-Due
 *
 * Collect/settle unpaid cancellation fees and enforce COD blocks for API checkout.
 */
class FoodCancellationFeeDueService
{
    /**
     * Sum of unpaid cancellation fee dues for a user.
     */
    public function outstandingAmount(int $userId): float
    {
        return round(
            (float) FoodCancellationFeeDue::query()
                ->where('user_id', $userId)
                ->where('is_paid', false)
                ->sum('amount'),
            2
        );
    }

    /**
     * Outstanding fee amount and whether cash-on-delivery is allowed.
     *
     * @return array{
     *   outstanding_amount: float,
     *   cash_allowed: bool,
     *   cash_block_message: string|null
     * }
     */
    public function paymentConstraints(User $user): array
    {
        $outstanding = $this->outstandingAmount((int) $user->id);
        $blocked = $outstanding > 0;

        return [
            'outstanding_amount' => $outstanding,
            'cash_allowed' => ! $blocked,
            'cash_block_message' => $blocked
                ? sprintf(
                    'Cash on delivery is blocked until you clear your cancellation fee due of %s. Add money to your wallet or pay with wallet/online.',
                    number_format($outstanding, 2, '.', '')
                )
                : null,
        ];
    }

    /**
     * Throw if the user has unpaid dues blocking cash payment.
     */
    public function assertCashAllowed(User $user): void
    {
        $constraints = $this->paymentConstraints($user);

        if ($constraints['cash_allowed']) {
            return;
        }

        throw ValidationException::withMessages([
            'payment_method' => $constraints['cash_block_message'],
        ]);
    }

    /**
     * Debit wallet immediately when possible; otherwise record an unpaid due and block COD.
     *
     * @return array{
     *   mode: string,
     *   amount: float,
     *   is_paid: bool,
     *   due_id: string|null,
     *   message: string|null
     * }
     */
    public function collectCustomerFee(
        FoodOrder $order,
        FoodOrderCancellation $cancellation,
        float $fee
    ): array {
        $fee = round(max(0, $fee), 2);

        if ($fee <= 0 || $order->is_paid) {
            return [
                'mode' => 'none',
                'amount' => 0.0,
                'is_paid' => true,
                'due_id' => null,
                'message' => null,
            ];
        }

        $existing = FoodCancellationFeeDue::query()
            ->where('food_order_id', $order->id)
            ->first();

        if ($existing) {
            return [
                'mode' => $existing->is_paid ? 'wallet_debit' : 'wallet_due',
                'amount' => (float) $existing->amount,
                'is_paid' => (bool) $existing->is_paid,
                'due_id' => $existing->id,
                'message' => $existing->is_paid
                    ? sprintf('Cancellation fee of %s was deducted from your wallet.', number_format((float) $existing->amount, 2, '.', ''))
                    : sprintf(
                        'Cancellation fee of %s is due on your wallet. Cash on delivery is blocked until cleared.',
                        number_format((float) $existing->amount, 2, '.', '')
                    ),
            ];
        }

        return DB::transaction(function () use ($order, $cancellation, $fee) {
            $wallet = UserWallet::firstOrCreate(['user_id' => $order->user_id]);
            $balance = (float) $wallet->amount_balance;

            if ($balance >= $fee) {
                $wallet->amount_balance = round($balance - $fee, 2);
                $wallet->amount_spent = round((float) $wallet->amount_spent + $fee, 2);
                $wallet->save();

                UserWalletHistory::create([
                    'user_id' => $order->user_id,
                    'amount' => $fee,
                    'transaction_id' => $order->id,
                    'remarks' => WalletRemarks::FOOD_CANCEL_FEE,
                    'is_credit' => false,
                ]);

                $due = FoodCancellationFeeDue::query()->create([
                    'user_id' => $order->user_id,
                    'food_order_id' => $order->id,
                    'food_order_cancellation_id' => $cancellation->id,
                    'amount' => $fee,
                    'is_paid' => true,
                    'paid_via' => 'wallet',
                    'paid_at' => now(),
                    'meta' => ['collection' => 'immediate_wallet_debit'],
                ]);

                return [
                    'mode' => 'wallet_debit',
                    'amount' => $fee,
                    'is_paid' => true,
                    'due_id' => $due->id,
                    'message' => sprintf(
                        'Cancellation fee of %s was deducted from your wallet.',
                        number_format($fee, 2, '.', '')
                    ),
                ];
            }

            $due = FoodCancellationFeeDue::query()->create([
                'user_id' => $order->user_id,
                'food_order_id' => $order->id,
                'food_order_cancellation_id' => $cancellation->id,
                'amount' => $fee,
                'is_paid' => false,
                'meta' => ['collection' => 'wallet_due'],
            ]);

            return [
                'mode' => 'wallet_due',
                'amount' => $fee,
                'is_paid' => false,
                'due_id' => $due->id,
                'message' => sprintf(
                    'Cancellation fee of %s is due on your wallet. Cash on delivery is blocked until you clear this balance.',
                    number_format($fee, 2, '.', '')
                ),
            ];
        });
    }

    /**
     * Settle unpaid dues from wallet (FIFO, full fee amounts only).
     *
     * @return array{settled_amount: float, remaining_amount: float, settled_count: int}
     */
    public function settleFromWallet(User $user, ?string $settledFoodOrderId = null): array
    {
        return DB::transaction(function () use ($user, $settledFoodOrderId) {
            $wallet = UserWallet::firstOrCreate(['user_id' => $user->id]);
            $balance = (float) $wallet->amount_balance;
            $settledAmount = 0.0;
            $settledCount = 0;

            $dues = FoodCancellationFeeDue::query()
                ->where('user_id', $user->id)
                ->where('is_paid', false)
                ->orderBy('created_at')
                ->lockForUpdate()
                ->get();

            foreach ($dues as $due) {
                $amount = round((float) $due->amount, 2);
                if ($amount <= 0) {
                    $due->update([
                        'is_paid' => true,
                        'paid_via' => 'wallet',
                        'paid_at' => now(),
                        'settled_food_order_id' => $settledFoodOrderId,
                    ]);
                    $settledCount++;

                    continue;
                }

                if ($balance < $amount) {
                    break;
                }

                $balance = round($balance - $amount, 2);
                $wallet->amount_balance = $balance;
                $wallet->amount_spent = round((float) $wallet->amount_spent + $amount, 2);
                $wallet->save();

                UserWalletHistory::create([
                    'user_id' => $user->id,
                    'amount' => $amount,
                    'transaction_id' => $due->food_order_id,
                    'remarks' => WalletRemarks::FOOD_CANCEL_FEE,
                    'is_credit' => false,
                ]);

                $due->update([
                    'is_paid' => true,
                    'paid_via' => 'wallet',
                    'paid_at' => now(),
                    'settled_food_order_id' => $settledFoodOrderId,
                    'meta' => array_merge($due->meta ?? [], ['collection' => 'wallet_settlement']),
                ]);

                $settledAmount = round($settledAmount + $amount, 2);
                $settledCount++;
            }

            return [
                'settled_amount' => $settledAmount,
                'remaining_amount' => $this->outstandingAmount((int) $user->id),
                'settled_count' => $settledCount,
            ];
        });
    }

    /**
     * Preview messaging for unpaid COD cancel quotes.
     */
    public function previewCollectionMessage(FoodOrder $order, float $fee): ?array
    {
        $fee = round(max(0, $fee), 2);

        if ($order->is_paid || $fee <= 0) {
            return null;
        }

        $wallet = UserWallet::query()->where('user_id', $order->user_id)->first();
        $balance = (float) ($wallet?->amount_balance ?? 0);

        if ($balance >= $fee) {
            return [
                'mode' => 'wallet_debit',
                'amount' => $fee,
                'cod_will_be_blocked' => false,
                'message' => sprintf(
                    'Cancellation fee of %s will be deducted from your wallet.',
                    number_format($fee, 2, '.', '')
                ),
            ];
        }

        return [
            'mode' => 'wallet_due',
            'amount' => $fee,
            'cod_will_be_blocked' => true,
            'message' => sprintf(
                'Cancellation fee of %s will be due on your wallet. Cash on delivery will be blocked until you clear this balance.',
                number_format($fee, 2, '.', '')
            ),
        ];
    }
}
