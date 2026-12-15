<?php

namespace Modules\Courier\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Admin\Driver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Enums\CourierStopStatus;
use Modules\Courier\Enums\CourierStopType;
use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Service-Earnings
 *
 * Turns a completed job into money movements, exactly once:
 *
 *  - wallet-paid fee -> the customer already paid the platform, so credit the driver's wallet
 *    with their share;
 *  - cash-paid fee   -> the driver is holding the cash, so post what they owe the platform
 *    (commission + tax) to the shared cash ledger;
 *  - goods cash (COD) collected from recipients -> always owed to the platform in full.
 *
 * Safe to call repeatedly: `settled_at` plus per-entry idempotency keys mean a retry can never
 * double-pay or double-charge.
 */
class CourierEarningsService
{
    /**
     * Failure reasons that are the customer's side of things, so the driver is compensated for
     * the wasted trip. "other" is deliberately absent: unexplained failures get an admin's eyes
     * before any money moves, which is what stops failing jobs from being a way to earn.
     */
    public const CALLOUT_REASONS = ['sender_unavailable', 'wrong_address', 'recipient_unavailable', 'recipient_refused'];

    public function __construct(
        private readonly CourierCodLedgerService $ledger,
        private readonly CourierPaymentService $payments,
        private readonly CourierCodPayoutService $payouts,
    ) {
    }

    /** @return bool whether this call posted anything (false = already settled / nothing to do) */
    public function settle(CourierOrder $order): bool
    {
        return DB::transaction(function () use ($order) {
            $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->first();

            if (! $locked
                || $locked->status !== CourierOrderStatus::Completed->value
                || $locked->settled_at !== null
                || ! $locked->claimed_by_driver_id) {
                return false;
            }

            $driverId = (int) $locked->claimed_by_driver_id;

            // A platform-funded job (marketplace) pays its driver from the platform; a wallet job from the prepaid fee.
            if ((in_array($locked->payment_method, ['wallet', 'online'], true) && $locked->is_paid) || $locked->payment_method === 'platform_funded') {
                $this->creditDriverWallet($locked, $driverId, round((float) $locked->driver_amount, 2), WalletRemarks::COURIER_DELIVERY_EARNING);
            }

            // A tip chosen at checkout was held with the fare: now that the job is delivered it is the driver's.
            if ($locked->tip_status === 'held') {
                $this->creditDriverWallet($locked, $driverId, round((float) $locked->tip_amount, 2), WalletRemarks::COURIER_TIP_EARNING);
                $locked->forceFill(['tip_status' => 'paid', 'tip_paid_at' => now()]);
            }

            // A discounted cash job: the driver collects less than their share, and the platform (which funds
            // the promo) makes up the difference through their wallet.
            if ($locked->payment_method === 'cash' && (float) $locked->discount > 0) {
                $shortfall = round(max((float) $locked->driver_amount - (float) $locked->total_price, 0), 2);
                $this->creditDriverWallet($locked, $driverId, $shortfall, WalletRemarks::COURIER_PROMO_COMPENSATION);
            }

            $goodsCash = round((float) $locked->stops()
                ->where('type', CourierStopType::Dropoff->value)
                ->where('status', CourierStopStatus::Completed->value)
                ->sum('cod_amount'), 2);

            if ($this->ledger->involvesCash($locked)) {
                if (! $this->ledger->isAvailable()) {
                    // Cannot record the cash liability yet: leave unsettled so the sweep retries.
                    Log::warning('Courier settlement waiting: cash ledger unavailable', ['order_id' => $locked->id]);

                    return false;
                }

                $this->ledger->postCompletion($locked, $driverId, $goodsCash);
            }

            // Goods cash the driver now owes the platform is also owed on to the sender.
            $this->payouts->schedule($locked, $goodsCash);

            $locked->forceFill(['settled_at' => now()])->save();
            $order->settled_at = $locked->settled_at;

            return true;
        });
    }

    /**
     * What a driver earns for a failed job: a share of their normal pay, but only if they were
     * actually there (a GPS-VERIFIED arrival at the stop that failed) and the reason was not theirs to own.
     * Pure decision, no side effects.
     */
    public function calloutFeeFor(CourierOrder $order): float
    {
        if (! $order->claimed_by_driver_id || ! $this->eligibleForCallout($order)) {
            return 0.0;
        }

        $enabled = get_settings('courier_callout_fee_enabled');
        if ($enabled !== null && $enabled !== '' && (int) $enabled !== 1) {
            return 0.0;
        }

        $percent = (float) (get_settings('courier_callout_fee_percent') ?? 50);
        if ($percent <= 0) {
            return 0.0;
        }

        // Failed job: they turned up at a stop that failed for a customer-side reason.
        // Cancelled by a dispatcher or the customer: they had turned up at any stop (the cancellation is
        // not their doing, so the reason code does not matter).
        $turnedUp = $order->status === CourierOrderStatus::Cancelled->value
            ? $order->stops()->where('arrival_verified', true)->exists()
            : $order->stops()
                ->where('status', CourierStopStatus::Failed->value)
                ->where('arrival_verified', true)
                ->whereIn('failure_reason_code', self::CALLOUT_REASONS)
                ->exists();

        if (! $turnedUp) {
            return 0.0;
        }

        if ($this->calloutCapReached($order)) {
            Log::info('Courier call-out fee withheld: driver at daily cap', ['order_id' => $order->id, 'driver_id' => $order->claimed_by_driver_id]);

            return 0.0;
        }

        return round((float) $order->driver_amount * min($percent, 100) / 100, 2);
    }

    /**
     * A driver can only be paid so many call-out fees in a rolling 24 hours (failed jobs and
     * compensated cancellations together), so a run of them cannot be farmed. 0 = no cap.
     * The job itself is unaffected; only the fee is withheld.
     */
    public function calloutCapReached(CourierOrder $order): bool
    {
        $cap = (int) round((float) (get_settings('courier_callout_max_per_day') ?? 3));
        if ($cap <= 0) {
            return false;
        }

        // Counted back from when this job was settled (or now, if it is still being decided).
        $at = $order->settled_at ?? now();

        return CourierOrder::query()
            ->where('claimed_by_driver_id', $order->claimed_by_driver_id)
            ->whereKeyNot($order->id)
            ->where('callout_fee', '>', 0)
            ->where('settled_at', '>=', $at->copy()->subDay())
            ->where('settled_at', '<=', $at)
            ->count() >= $cap;
    }

    /**
     * Pay a call-out fee the automatic rules declined, after an admin has looked at the job.
     * Never more than the driver's normal pay for it; only once; only if nothing was paid.
     *
     * @throws \Modules\Courier\Exceptions\CourierException
     */
    public function payCalloutManually(CourierOrder $order, float $amount): float
    {
        return DB::transaction(function () use ($order, $amount) {
            $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();
            $amount = round($amount, 2);

            if (! $locked->claimed_by_driver_id
                || ! in_array($locked->status, [CourierOrderStatus::Failed->value, CourierOrderStatus::Cancelled->value], true)
                || (float) $locked->callout_fee > 0) {
                throw new \Modules\Courier\Exceptions\CourierException('callout_not_payable', 'No call-out fee can be paid on this job.', 409);
            }
            if ($amount <= 0 || $amount > round((float) $locked->driver_amount, 2)) {
                throw new \Modules\Courier\Exceptions\CourierException('callout_amount_invalid', 'The fee must be above zero and no more than the driver\'s normal pay for this job.', 422);
            }

            $this->creditDriverWallet($locked, (int) $locked->claimed_by_driver_id, $amount, WalletRemarks::COURIER_CALLOUT_FEE);
            $locked->forceFill(['callout_fee' => $amount, 'settled_at' => $locked->settled_at ?? now()])->save();

            return $amount;
        });
    }

    /**
     * Only two endings can owe a call-out fee: a job that failed, or one a dispatcher or the customer
     * cancelled. A system cancellation (expiry, housekeeping) does not.
     */
    private function eligibleForCallout(CourierOrder $order): bool
    {
        return $order->status === CourierOrderStatus::Failed->value
            || ($order->status === CourierOrderStatus::Cancelled->value && in_array($order->cancelled_by, CourierOrderService::COMPENSATED_CANCELLERS, true));
    }

    /**
     * Pay the call-out fee for a failed job, once. `settled_at` records that the decision was made
     * (even when the answer was "no fee"), so the sweep never revisits it and a retry cannot pay twice.
     *
     * @return float the amount paid (0 if none was due)
     */
    public function payCalloutFee(CourierOrder $order): float
    {
        return DB::transaction(function () use ($order) {
            $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || ! $this->eligibleForCallout($locked) || $locked->settled_at !== null) {
                return 0.0;
            }

            $fee = $this->calloutFeeFor($locked);

            if ($fee > 0) {
                $this->creditDriverWallet($locked, (int) $locked->claimed_by_driver_id, $fee, WalletRemarks::COURIER_CALLOUT_FEE);
            }

            $locked->forceFill(['callout_fee' => $fee, 'settled_at' => now()])->save();
            $order->callout_fee = $fee;
            $order->settled_at = $locked->settled_at;

            return $fee;
        });
    }

    /** Retry the call-out decision for failed jobs that missed it (an error right after the job failed). */
    public function payCalloutPending(int $limit = 100): int
    {
        $paid = 0;

        CourierOrder::query()
            ->where(fn ($q) => $q
                ->where('status', CourierOrderStatus::Failed->value)
                ->orWhere(fn ($c) => $c->where('status', CourierOrderStatus::Cancelled->value)->whereIn('cancelled_by', CourierOrderService::COMPENSATED_CANCELLERS)))
            ->whereNull('settled_at')
            ->whereNotNull('claimed_by_driver_id')
            ->where('updated_at', '<=', now()->subMinute())
            ->orderBy('updated_at')
            ->limit($limit)
            ->get()
            ->each(function (CourierOrder $order) use (&$paid) {
                try {
                    if ($this->payCalloutFee($order) > 0) {
                        $paid++;
                    }
                } catch (\Throwable $e) {
                    Log::error('Courier call-out fee failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                }
            });

        return $paid;
    }

    /**
     * A job that ended with nothing delivered gives the customer their money back, in full.
     *
     * Only a prepaid (wallet) fee needs returning: a cash fee is collected from the customer on
     * delivery, so a failed job never took it. The driver earns nothing on a failed job.
     * Safe to repeat: `refundWallet` clears `is_paid`, so it can only ever pay out once.
     *
     * @return bool whether money was returned
     */
    public function refundFailed(CourierOrder $order): bool
    {
        $fresh = CourierOrder::query()->find($order->id);

        if (! $fresh || $fresh->status !== CourierOrderStatus::Failed->value) {
            return false;
        }

        return $this->payments->refundWallet($fresh);
    }

    /** Retry refunds for failed jobs that missed theirs (an error right after the job failed). */
    public function refundFailedPending(int $limit = 100): int
    {
        $refunded = 0;

        CourierOrder::query()
            ->where('status', CourierOrderStatus::Failed->value)
            ->whereIn('payment_method', ['wallet', 'online'])
            ->where('is_paid', true)
            ->where('updated_at', '<=', now()->subMinute())
            ->orderBy('updated_at')
            ->limit($limit)
            ->get()
            ->each(function (CourierOrder $order) use (&$refunded) {
                try {
                    if ($this->refundFailed($order)) {
                        $refunded++;
                    }
                } catch (\Throwable $e) {
                    Log::error('Courier failed-job refund failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                }
            });

        return $refunded;
    }

    /**
     * Retry settlement for completed jobs that missed it (an error after the job committed, or a
     * ledger that was briefly unavailable). Skips very fresh jobs so it never races the
     * in-request settlement.
     */
    public function settlePending(int $limit = 100): int
    {
        $settled = 0;

        CourierOrder::query()
            ->where('status', CourierOrderStatus::Completed->value)
            ->whereNull('settled_at')
            ->whereNotNull('claimed_by_driver_id')
            ->where('updated_at', '<=', now()->subMinute())
            ->orderBy('updated_at')
            ->limit($limit)
            ->get()
            ->each(function (CourierOrder $order) use (&$settled) {
                try {
                    if ($this->settle($order)) {
                        $settled++;
                    }
                } catch (\Throwable $e) {
                    Log::error('Courier settlement failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                }
            });

        return $settled;
    }

    public function creditDriverWallet(CourierOrder $order, int $driverId, float $amount, string $remarks): void
    {
        $driver = Driver::query()->find($driverId);
        if (! $driver || $amount <= 0) {
            return;
        }

        $already = $driver->driverWalletHistory()
            ->where('transaction_id', $order->id)
            ->where('remarks', $remarks)
            ->exists();
        if ($already) {
            return;
        }

        $wallet = $driver->driverWallet ?: $driver->driverWallet()->create([
            'amount_added' => 0,
            'amount_balance' => 0,
            'amount_spent' => 0,
        ]);

        $wallet->amount_added = round((float) $wallet->amount_added + $amount, 2);
        $wallet->amount_balance = round((float) $wallet->amount_balance + $amount, 2);
        $wallet->save();

        $driver->driverWalletHistory()->create([
            'amount' => $amount,
            'transaction_id' => $order->id,
            'remarks' => $remarks,
            'request_id' => null,
            'is_credit' => true,
        ]);
    }
}
