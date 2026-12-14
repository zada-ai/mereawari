<?php

namespace Modules\Courier\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Payment\UserWallet;
use App\Models\Payment\UserWalletHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Courier\Enums\CourierOrderStatus;
use Modules\Courier\Enums\CourierParcelStatus;
use Modules\Courier\Enums\CourierStopStatus;
use Modules\Courier\Enums\CourierStopType;
use Modules\Courier\Exceptions\CourierException;
use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Service-Partial-Refund
 *
 * A job can finish "completed" with some parcels undelivered. The customer then gets back the
 * charges that belong to those parcels:
 *
 *   refund = ( size add-on of every undelivered parcel
 *            + extra-stop fee x number of failed stops )  x  (1 + tax rate)
 *
 * They still pay the base trip and the distance, because the driver made that trip. The driver
 * keeps their full normal pay; the platform bears the refund (same stance as a fully failed job).
 *
 * The money goes to the customer's wallet, including when they paid cash (the driver has already
 * collected the cash fee in full, so the cash ledger is left alone). A walk-in booking has no
 * wallet, so it is flagged for an admin to settle by hand.
 *
 * Decided exactly once per job: `partial_refund_status` is set whatever the answer, and the wallet
 * history independently prevents a second credit.
 */
class CourierPartialRefundService
{
    public const NONE = 'none';
    public const PAID = 'paid';
    public const MANUAL = 'manual';

    /** Pure calculation: how much, and for how many parcels. Moves no money. @return array{amount: float, parcels: int} */
    public function amountFor(CourierOrder $order): array
    {
        $none = ['amount' => 0.0, 'parcels' => 0];

        $enabled = get_settings('courier_partial_refund_enabled');
        if ($order->status !== CourierOrderStatus::Completed->value
            || ($enabled !== null && $enabled !== '' && (int) $enabled !== 1)) {
            return $none;
        }

        $undelivered = $order->parcels()->where('status', '!=', CourierParcelStatus::Delivered->value)->get();
        if ($undelivered->isEmpty()) {
            return $none;
        }

        $stopCount = $order->stops()->count();
        $failedStops = $order->stops()->where('status', CourierStopStatus::Failed->value)->count();

        // Extra-stop fees are charged per stop beyond the first pickup and first drop-off, and are
        // equal per stop, so each failed stop gives back one share (never more than was charged).
        $extraStops = max($stopCount - 2, 0);
        $perExtraStop = $extraStops > 0 ? (float) $order->extra_stop_fare / $extraStops : 0.0;
        $extraRefund = min($failedStops, $extraStops) * $perExtraStop;

        $sizeRefund = (float) $undelivered->sum('size_fare');

        // Tax was charged on the whole subtotal, so the same rate applies to what is given back.
        $subtotal = (float) $order->total_price - (float) $order->service_tax;
        $taxRate = $subtotal > 0 ? (float) $order->service_tax / $subtotal : 0.0;

        // A COD drop-off that failed collected no goods cash, so the handling fee charged for it goes back
        // too: its share of the job's COD fee, in proportion to the goods cash it was meant to collect.
        $codRefund = 0.0;
        if ((float) $order->cod_amount > 0 && (float) $order->cod_fee > 0) {
            $failedCod = (float) $order->stops()
                ->where('type', CourierStopType::Dropoff->value)
                ->where('status', CourierStopStatus::Failed->value)
                ->sum('cod_amount');
            $codRefund = min($failedCod / (float) $order->cod_amount, 1.0) * (float) $order->cod_fee;
        }

        $amount = round(($sizeRefund + $extraRefund + $codRefund) * (1 + $taxRate), 2);
        $amount = min($amount, round((float) $order->total_price, 2));

        return ['amount' => max($amount, 0.0), 'parcels' => $undelivered->count()];
    }

    /**
     * Decide and pay. Idempotent.
     *
     * @return float the amount credited to a wallet now (0 if none, or flagged for manual payment)
     */
    public function compensate(CourierOrder $order): float
    {
        return DB::transaction(function () use ($order) {
            $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->first();

            if (! $locked || $locked->status !== CourierOrderStatus::Completed->value || $locked->partial_refund_status !== null) {
                return 0.0;
            }

            ['amount' => $amount, 'parcels' => $parcels] = $this->amountFor($locked);

            if ($amount <= 0) {
                $locked->forceFill(['partial_refund_status' => self::NONE])->save();

                return 0.0;
            }

            $base = ['partial_refund_amount' => $amount, 'partial_refund_parcels' => $parcels];

            if (! $locked->user_id) {
                $locked->forceFill($base + ['partial_refund_status' => self::MANUAL])->save();

                return 0.0;
            }

            $already = UserWalletHistory::query()
                ->where('user_id', $locked->user_id)
                ->where('transaction_id', $locked->id)
                ->where('remarks', WalletRemarks::COURIER_PARTIAL_REFUND)
                ->exists();

            if (! $already) {
                $wallet = UserWallet::query()->firstOrCreate(['user_id' => $locked->user_id]);
                $wallet->amount_balance = round((float) $wallet->amount_balance + $amount, 2);
                $wallet->amount_added = round((float) $wallet->amount_added + $amount, 2);
                $wallet->save();

                UserWalletHistory::query()->create([
                    'user_id' => $locked->user_id,
                    'amount' => $amount,
                    'transaction_id' => $locked->id,
                    'remarks' => WalletRemarks::COURIER_PARTIAL_REFUND,
                    'is_credit' => true,
                ]);
            }

            $locked->forceFill($base + ['partial_refund_status' => self::PAID, 'partial_refunded_at' => now()])->save();
            $order->partial_refund_status = self::PAID;

            return $already ? 0.0 : $amount;
        });
    }

    /** Retry the decision for completed jobs that missed it. @return int how many were credited */
    public function compensatePending(int $limit = 100): int
    {
        $credited = 0;

        CourierOrder::query()
            ->where('status', CourierOrderStatus::Completed->value)
            ->whereNotNull('settled_at')           // only after the normal money has been settled
            ->whereNull('partial_refund_status')
            ->where('updated_at', '<=', now()->subMinute())
            ->orderBy('updated_at')
            ->limit($limit)
            ->get()
            ->each(function (CourierOrder $order) use (&$credited) {
                try {
                    if ($this->compensate($order) > 0) {
                        $credited++;
                    }
                } catch (\Throwable $e) {
                    Log::error('Courier partial refund failed', ['order_id' => $order->id, 'error' => $e->getMessage()]);
                }
            });

        return $credited;
    }

    /** An admin settled a walk-in customer's refund outside the system: record it so it is not paid twice. */
    public function markPaidManually(CourierOrder $order, string $note): CourierOrder
    {
        return DB::transaction(function () use ($order, $note) {
            $locked = CourierOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($locked->partial_refund_status !== self::MANUAL) {
                throw new CourierException('refund_not_changeable', 'This refund is '.($locked->partial_refund_status ?? 'not applicable').' and cannot be changed that way.', 409);
            }

            $locked->forceFill([
                'partial_refund_status' => self::PAID,
                'partial_refunded_at' => now(),
                'partial_refund_note' => $note,
            ])->save();

            return $locked->fresh();
        });
    }
}
