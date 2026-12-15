<?php

namespace Modules\Courier\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use Illuminate\Support\Facades\DB;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Service-Payment
 *
 * Wallet charge/refund for courier fees; an online (gateway) payment is refunded to the wallet too. Cash is settled with the driver and is not handled
 * here (a courier cash ledger is a later phase). Online gateways are not supported yet.
 *
 * `is_paid` is the single source of truth: a wallet charge sets it, a refund clears it, so a
 * refund can never be issued twice for the same charge.
 */
class CourierPaymentService
{
    /** @var list<string> */
    public const ONLINE = 'online';

    /** Methods the app can be offered: cash, the wallet, and online when a gateway is set up (see availableMethods). */
    public const METHODS = ['cash', 'wallet'];

    /** Not offered to customers: set only by modules that collected the money themselves. */
    public const PLATFORM_FUNDED = 'platform_funded';

    public function __construct(private readonly CourierCodLedgerService $ledger)
    {
    }

    /** Payment methods this install can actually honour right now. */
    public function availableMethods(): array
    {
        $methods = $this->ledger->isAvailable() ? self::METHODS : ['wallet'];

        return $this->onlineAvailable() ? [...$methods, self::ONLINE] : $methods;
    }

    /** Online payment is offered when the admin allows it and at least one payment gateway is switched on. */
    public function onlineAvailable(): bool
    {
        $setting = get_settings('courier_online_payment_enabled');
        if ($setting !== null && $setting !== '' && (int) $setting !== 1) {
            return false;
        }

        return count($this->enabledGateways()) > 0;
    }

    /** @return list<array<string, mixed>> the payment gateways switched on, each with its payment page address */
    public function enabledGateways(): array
    {
        try {
            return array_values(array_filter(
                app(\App\Services\PaymentGatewayListService::class)->listForApi(false),
                fn ($g) => ! empty($g['enabled']) && ! empty($g['url'])
            ));
        } catch (\Throwable) {
            return [];
        }
    }

    /**
     * Reject combinations we cannot honour before anything is created.
     *
     * @throws CourierException
     */
    public function assertPayable(string $method, string $payer, ?int $userId, float $goodsCash = 0): void
    {
        if (! in_array($method, [...self::METHODS, self::ONLINE, self::PLATFORM_FUNDED], true)) {
            throw new CourierException('unsupported_payment_method', 'That payment method is not available for courier jobs.');
        }

        // Cash (the fee, or goods money collected from recipients) is tracked in the shared driver
        // cash ledger; without it the platform's share could never be collected.
        if (($method === 'cash' || $goodsCash > 0) && ! $this->ledger->isAvailable()) {
            throw new CourierException('cash_unavailable', 'Cash payments are not available right now.');
        }

        if ($method === self::ONLINE) {
            if (! $userId) {
                throw new CourierException('online_needs_customer', 'Online payment needs a customer account.');
            }
            if ($payer !== 'sender') {
                throw new CourierException('online_sender_only', 'Only the sender can pay online.');
            }
            if (! $this->onlineAvailable()) {
                throw new CourierException('online_unavailable', 'Online payment is not available right now.');
            }
        }

        if ($method === 'wallet') {
            if (! $userId) {
                throw new CourierException('wallet_needs_customer', 'Wallet payment needs a customer account.');
            }
            if ($payer !== 'sender') {
                throw new CourierException('wallet_sender_only', 'Only the sender can pay from a wallet.');
            }
        }
    }

    /**
     * Debit the customer's wallet for the order total. Call inside the order-creation transaction
     * so an insufficient balance rolls the whole order back.
     *
     * @throws CourierException
     */
    public function chargeWallet(CourierOrder $order): void
    {
        $amount = round((float) $order->total_price, 2);
        // A tip chosen at checkout is charged with the fare and held until the job is delivered.
        $tip = round((float) $order->tip_amount, 2);

        $wallet = UserWallet::query()->firstOrCreate(['user_id' => $order->user_id]);
        $wallet = UserWallet::query()->whereKey($wallet->getKey())->lockForUpdate()->first();

        if ($amount + $tip > (float) $wallet->amount_balance) {
            throw new CourierException('insufficient_wallet', 'Your wallet balance is too low for this job.');
        }

        $wallet->amount_balance = (float) $wallet->amount_balance - $amount - $tip;
        $wallet->amount_spent = (float) $wallet->amount_spent + $amount + $tip;
        $wallet->save();

        UserWalletHistory::query()->create([
            'user_id' => $order->user_id,
            'amount' => $amount,
            'transaction_id' => $order->id,
            'remarks' => WalletRemarks::COURIER_ORDER_PAYMENT,
            'is_credit' => false,
        ]);

        if ($tip > 0) {
            UserWalletHistory::query()->create([
                'user_id' => $order->user_id,
                'amount' => $tip,
                'transaction_id' => $order->id,
                'remarks' => WalletRemarks::COURIER_TIP_PAYMENT,
                'is_credit' => false,
            ]);
        }

        $order->forceFill(['is_paid' => true, 'tip_status' => $tip > 0 ? 'held' : null])->save();
    }

    /**
     * Return a wallet payment, less `$keep` (a cancellation fee the platform keeps). No-op for
     * unpaid, cash, or already-refunded orders.
     *
     * @return bool whether money was returned
     */
    public function refundWallet(CourierOrder $order, float $keep = 0): bool
    {
        return DB::transaction(function () use ($order, $keep) {
            $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || ! $locked->is_paid || ! in_array($locked->payment_method, ['wallet', self::ONLINE], true) || ! $locked->user_id) {
                return false;
            }

            $keep = max(min(round($keep, 2), (float) $locked->total_price), 0);
            $amount = round((float) $locked->total_price - $keep, 2);
            // A tip that never reached the driver goes back in full, whatever the cancellation fee.
            $tip = $locked->tip_status === 'held' ? round((float) $locked->tip_amount, 2) : 0.0;

            if ($amount <= 0 && $tip <= 0) {
                $locked->forceFill(['is_paid' => false])->save();
                $order->is_paid = false;

                return false;
            }

            $wallet = UserWallet::query()->firstOrCreate(['user_id' => $locked->user_id]);
            $wallet->amount_balance = (float) $wallet->amount_balance + $amount + $tip;
            $wallet->amount_added = (float) $wallet->amount_added + $amount + $tip;
            $wallet->save();

            if ($amount > 0) {
                UserWalletHistory::query()->create([
                    'user_id' => $locked->user_id,
                    'amount' => $amount,
                    'transaction_id' => $locked->id,
                    'remarks' => WalletRemarks::COURIER_ORDER_REFUND,
                    'is_credit' => true,
                ]);
            }
            if ($tip > 0) {
                UserWalletHistory::query()->create([
                    'user_id' => $locked->user_id,
                    'amount' => $tip,
                    'transaction_id' => $locked->id,
                    'remarks' => WalletRemarks::COURIER_TIP_REFUND,
                    'is_credit' => true,
                ]);
            }

            $locked->forceFill(['is_paid' => false] + ($tip > 0 ? ['tip_status' => 'refunded'] : []))->save();
            $order->is_paid = false;
            if ($tip > 0) {
                $order->tip_status = 'refunded';
            }

            return true;
        });
    }
}
