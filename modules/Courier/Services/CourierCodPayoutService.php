<?php

namespace Modules\Courier\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Service-Cod-Payout
 *
 * Pays the SENDER the goods cash a driver collected from recipients ("cash on delivery").
 *
 * The driver remits that cash to the platform (see CourierCodLedgerService); this is the other
 * half: the platform passing it on. The sender is the account that booked the job and is credited
 * to their wallet, after a hold (default 24h) so a dispute can be raised before money leaves.
 * Walk-in bookings have no wallet to credit, so they are flagged for an admin to pay out by hand.
 *
 * Statuses: held -> paid | manual -> paid | withheld -> held. `paid` is final and the wallet
 * history guards the money independently of the status, so a payout can never happen twice.
 */
class CourierCodPayoutService
{
    public const HELD = 'held';
    public const PAID = 'paid';
    public const MANUAL = 'manual';
    public const WITHHELD = 'withheld';

    public function __construct(private readonly CourierSettingsService $settings)
    {
    }

    /**
     * Record that goods cash is owed to the sender. Called while an order settles; moves no money.
     * Idempotent: an order already scheduled is left exactly as it is.
     */
    public function schedule(CourierOrder $order, float $goodsCash): void
    {
        $goodsCash = round($goodsCash, 2);

        if ($goodsCash <= 0 || $order->cod_payout_status !== null) {
            return;
        }

        $order->forceFill([
            'cod_payout_amount' => $goodsCash,
            'cod_payout_status' => $order->user_id ? self::HELD : self::MANUAL,
            'cod_payout_due_at' => $order->user_id
                ? now()->addHours($this->settings->codPayoutHoldHours())
                : null,
        ])->save();
    }

    /** Pay this order's payout now if it is held and its hold has passed. */
    public function payIfDue(CourierOrder $order): bool
    {
        $fresh = CourierOrder::query()->find($order->id);

        if (! $fresh || $fresh->cod_payout_status !== self::HELD || ! $fresh->cod_payout_due_at || $fresh->cod_payout_due_at->isFuture()) {
            return false;
        }

        return $this->creditWallet($fresh);
    }

    /** Pay every payout whose hold has passed. @return int how many were paid */
    public function payDue(int $limit = 100): int
    {
        $paid = 0;

        CourierOrder::query()
            ->where('cod_payout_status', self::HELD)
            ->where('cod_payout_due_at', '<=', now())
            ->orderBy('cod_payout_due_at')
            ->limit($limit)
            ->get()
            ->each(function (CourierOrder $order) use (&$paid) {
                try {
                    if ($this->creditWallet($order)) {
                        $paid++;
                    }
                } catch (\Throwable $e) {
                    Log::error('Courier COD payout failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                }
            });

        return $paid;
    }

    /** Freeze a payout (a dispute, a suspected problem). Only before it is paid. */
    public function withhold(CourierOrder $order, string $reason): CourierOrder
    {
        return $this->transition($order, [self::HELD, self::MANUAL], function (CourierOrder $o) use ($reason) {
            $o->forceFill(['cod_payout_status' => self::WITHHELD, 'cod_payout_note' => $reason])->save();
        });
    }

    /** Lift a withhold. It goes back to waiting (held) or manual, and is due immediately. */
    public function resume(CourierOrder $order): CourierOrder
    {
        return $this->transition($order, [self::WITHHELD], function (CourierOrder $o) {
            $o->forceFill([
                'cod_payout_status' => $o->user_id ? self::HELD : self::MANUAL,
                'cod_payout_due_at' => $o->user_id ? now() : null,
                'cod_payout_note' => null,
            ])->save();
        });
    }

    /** An admin paid the sender outside the system (walk-in senders): record it so it is not paid twice. */
    public function markPaidManually(CourierOrder $order, string $note): CourierOrder
    {
        return $this->transition($order, [self::MANUAL], function (CourierOrder $o) use ($note) {
            $o->forceFill([
                'cod_payout_status' => self::PAID,
                'cod_paid_out_at' => now(),
                'cod_payout_note' => $note,
            ])->save();
        });
    }

    private function creditWallet(CourierOrder $order): bool
    {
        return DB::transaction(function () use ($order) {
            $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || $locked->cod_payout_status !== self::HELD || ! $locked->user_id) {
                return false;
            }

            $amount = round((float) $locked->cod_payout_amount, 2);

            // Belt and braces: even if the status were wrong, the same payout is never credited twice.
            $already = UserWalletHistory::query()
                ->where('user_id', $locked->user_id)
                ->where('transaction_id', $locked->id)
                ->where('remarks', WalletRemarks::COURIER_COD_PAYOUT)
                ->exists();

            if (! $already && $amount > 0) {
                $wallet = UserWallet::query()->firstOrCreate(['user_id' => $locked->user_id]);
                $wallet->amount_balance = round((float) $wallet->amount_balance + $amount, 2);
                $wallet->amount_added = round((float) $wallet->amount_added + $amount, 2);
                $wallet->save();

                UserWalletHistory::query()->create([
                    'user_id' => $locked->user_id,
                    'amount' => $amount,
                    'transaction_id' => $locked->id,
                    'remarks' => WalletRemarks::COURIER_COD_PAYOUT,
                    'is_credit' => true,
                ]);
            }

            $locked->forceFill(['cod_payout_status' => self::PAID, 'cod_paid_out_at' => now()])->save();
            $order->cod_payout_status = self::PAID;

            return ! $already;
        });
    }

    /** @param  list<string>  $allowedFrom */
    private function transition(CourierOrder $order, array $allowedFrom, \Closure $apply): CourierOrder
    {
        return DB::transaction(function () use ($order, $allowedFrom, $apply) {
            $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($locked->cod_payout_status, $allowedFrom, true)) {
                throw new CourierException(
                    'payout_not_changeable',
                    'This payout is '.($locked->cod_payout_status ?? 'not applicable').' and cannot be changed that way.',
                    409
                );
            }

            $apply($locked);

            return $locked->fresh();
        });
    }
}
