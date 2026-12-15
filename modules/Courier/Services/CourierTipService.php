<?php

namespace Modules\Courier\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;
use Modules\Courier\Support\CourierNotificationCopy;

/**
 * @group Courier-Service-Tip
 *
 * Tips are paid from the customer's wallet and go 100% to the driver. Two ways to give one:
 *  - at checkout (wallet jobs): charged with the fare and held until delivery, refunded with the
 *    fare if the job fails or is cancelled (see CourierPaymentService / CourierEarningsService);
 *  - after delivery (any job): debited from the wallet and credited to the driver immediately.
 * Cash is never tipped through the app: the customer can hand cash over directly.
 */
class CourierTipService
{
    public function __construct(
        private readonly CourierSettingsService $settings,
        private readonly CourierEarningsService $earnings,
    ) {
    }

    /** Public settings the app needs to draw the tip choices. */
    public function config(): array
    {
        return [
            'enabled' => $this->settings->tipsEnabled(),
            'presets' => $this->settings->tipPresets(),
            'max_amount' => $this->settings->tipMaxAmount(),
        ];
    }

    /**
     * Checkout tip rules, before anything is created.
     *
     * @throws CourierException
     */
    public function assertCheckoutTip(float $tip, string $paymentMethod, ?int $userId): void
    {
        if ($tip <= 0) {
            return;
        }
        $this->assertAmount($tip);

        if ($paymentMethod !== 'wallet' || ! $userId) {
            throw new CourierException('tip_wallet_only', 'Tips are paid from your wallet. You can tip after delivery instead.');
        }
    }

    public function canTip(CourierOrder $order, ?User $user = null): bool
    {
        return $this->settings->tipsEnabled()
            && ($user === null || (int) $order->user_id === (int) $user->id)
            && $order->user_id !== null
            && $order->status === CourierOrderStatus::Completed->value
            && $order->claimed_by_driver_id !== null
            && (float) $order->tip_amount <= 0;
    }

    /**
     * Tip the driver after delivery. One tip per job.
     *
     * @throws CourierException
     */
    public function payAfterDelivery(CourierOrder $order, User $user, float $amount): CourierOrder
    {
        $amount = round($amount, 2);
        $this->assertAmount($amount);

        return DB::transaction(function () use ($order, $user, $amount) {
            $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! $this->canTip($locked, $user)) {
                throw new CourierException('tip_not_allowed', 'This job cannot be tipped.');
            }

            $wallet = UserWallet::query()->firstOrCreate(['user_id' => $user->id]);
            $wallet = UserWallet::query()->whereKey($wallet->getKey())->lockForUpdate()->first();
            if ($amount > (float) $wallet->amount_balance) {
                throw new CourierException('insufficient_wallet', 'Your wallet balance is too low for this tip.');
            }

            $wallet->amount_balance = (float) $wallet->amount_balance - $amount;
            $wallet->amount_spent = (float) $wallet->amount_spent + $amount;
            $wallet->save();

            UserWalletHistory::query()->create([
                'user_id' => $user->id,
                'amount' => $amount,
                'transaction_id' => $locked->id,
                'remarks' => WalletRemarks::COURIER_TIP_PAYMENT,
                'is_credit' => false,
            ]);

            $this->earnings->creditDriverWallet($locked, (int) $locked->claimed_by_driver_id, $amount, WalletRemarks::COURIER_TIP_EARNING);

            $locked->forceFill(['tip_amount' => $amount, 'tip_status' => 'paid', 'tip_paid_at' => now()])->save();
            app(CourierCustomerNotificationService::class)->notify($locked, CourierNotificationCopy::TIP_THANKS);

            return $locked;
        });
    }

    private function assertAmount(float $amount): void
    {
        if (! $this->settings->tipsEnabled()) {
            throw new CourierException('tips_disabled', 'Tipping is not available right now.');
        }
        $max = $this->settings->tipMaxAmount();
        if ($amount <= 0 || ($max > 0 && $amount > $max)) {
            throw new CourierException('invalid_tip', 'That tip amount is not allowed.');
        }
    }
}
