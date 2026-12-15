<?php

namespace Modules\Courier\Services;

use App\Models\Driver\Cod\DriverCashLedger;
use App\Models\Driver\Cod\DriverCodBalance;
use App\Models\Driver\Cod\SettlementLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Courier\Models\CourierOrder;

/**
 * @group Courier-Service-Cod-Ledger
 *
 * Posts courier cash into the shared driver cash ledger, the same tables Food, Grocery and
 * Pharmacy use, so a driver has ONE amount owed platform-wide and the existing settlement and
 * COD-block machinery applies to courier unchanged.
 *
 * The ledger tables ship with the FoodDelivery module, so this service reports itself
 * unavailable (and cash jobs are refused) rather than silently skipping commission when they
 * are missing.
 */
class CourierCodLedgerService
{
    public function isAvailable(): bool
    {
        return Schema::hasTable('driver_cash_ledger')
            && Schema::hasTable('driver_cod_balances')
            && Schema::hasColumn('driver_cash_ledger', 'courier_order_id');
    }

    /** Shared platform switch (same setting Food uses). */
    private function isEnabled(): bool
    {
        $raw = get_settings('food_cod_settlement_enabled');

        return $raw === null || $raw === '' || (int) $raw === 1;
    }

    private function limit(): float
    {
        return max(0, (float) (get_settings('food_cod_outstanding_limit') ?: 2000));
    }

    private function blocksOnLimit(): bool
    {
        return (int) (get_settings('food_cod_block_on_limit') ?? 1) === 1;
    }

    public function balance(int $driverId): DriverCodBalance
    {
        return DriverCodBalance::query()->firstOrCreate(
            ['driver_id' => $driverId],
            ['outstanding_amount' => 0, 'lifetime_collected' => 0, 'lifetime_remitted' => 0]
        );
    }

    /**
     * Whether this driver may take jobs that involve cash right now.
     *
     * @return array{blocked: bool, outstanding_amount: float, limit: float}
     */
    public function status(int $driverId): array
    {
        if (! $this->isAvailable() || ! $this->isEnabled()) {
            return ['blocked' => false, 'outstanding_amount' => 0.0, 'limit' => $this->limit()];
        }

        $balance = $this->balance($driverId);
        $outstanding = round((float) $balance->outstanding_amount, 2);
        $limit = $this->limit();
        $blocked = $this->blocksOnLimit() && $limit > 0 && ($balance->cod_blocked_at !== null || $outstanding >= $limit);

        return ['blocked' => $blocked, 'outstanding_amount' => $outstanding, 'limit' => $limit];
    }

    /** Does this job put cash in the driver's hands (fee paid in cash, or goods cash to collect)? */
    public function involvesCash(CourierOrder $order): bool
    {
        return $order->payment_method === 'cash' || (float) $order->cod_amount > 0;
    }

    /**
     * Post what the driver owes after a completed job. Idempotent per job.
     *
     * Collected = the cash fee (when paid in cash) + goods cash taken from recipients.
     * Retained  = the driver's own share of a cash-paid fee (wallet-paid jobs pay the driver
     *             through the wallet instead).
     * Remittance (owed to the platform) = collected - retained.
     *
     * @param  float  $goodsCashCollected  COD actually collected at completed drop-offs
     */
    public function postCompletion(CourierOrder $order, int $driverId, float $goodsCashCollected): ?DriverCashLedger
    {
        if (! $this->isAvailable() || ! $this->isEnabled()) {
            return null;
        }

        $cashFee = $order->payment_method === 'cash' ? round((float) $order->total_price, 2) : 0.0;
        // The driver keeps their share out of the fee they collected. If a promo shrank that fee below their
        // share, they keep what they collected and the platform tops up the rest through their wallet.
        $retained = $order->payment_method === 'cash' ? round(min((float) $order->driver_amount, $cashFee), 2) : 0.0;
        $collected = round($cashFee + $goodsCashCollected, 2);
        $remittance = max(0, round($collected - $retained, 2));

        if ($collected <= 0) {
            return null;
        }

        $key = 'cod_remit:courier:'.$order->id;

        return DB::transaction(function () use ($order, $driverId, $collected, $retained, $remittance, $cashFee, $goodsCashCollected, $key) {
            if ($existing = DriverCashLedger::query()->where('idempotency_key', $key)->first()) {
                return $existing;
            }

            $balance = DriverCodBalance::query()->where('driver_id', $driverId)->lockForUpdate()->first()
                ?: $this->balance($driverId);

            $meta = [
                'order_no' => $order->order_no,
                'cash_fee' => $cashFee,
                'goods_cash' => $goodsCashCollected,
                'driver_share_retained' => $retained,
                'remittance' => $remittance,
            ];

            // Informational rows: they explain the remittance but do not move the amount owed.
            $this->append($balance, $driverId, DriverCashLedger::TYPE_COD_COLLECTED, DriverCashLedger::DIR_INCREASE, $collected, 'cod_collected:courier:'.$order->id, $order->id, $meta, false);
            $balance->lifetime_collected = round((float) $balance->lifetime_collected + $collected, 2);

            if ($retained > 0) {
                $this->append($balance, $driverId, DriverCashLedger::TYPE_EARNING_RETAINED, DriverCashLedger::DIR_DECREASE, $retained, 'earning_retained:courier:'.$order->id, $order->id, $meta, false);
            }

            $entry = null;
            if ($remittance > 0) {
                $entry = $this->append($balance, $driverId, DriverCashLedger::TYPE_REMITTANCE_DUE, DriverCashLedger::DIR_INCREASE, $remittance, $key, $order->id, $meta, true);
            }

            $balance->last_cod_at = now();
            $this->refreshBlockState($balance);
            $balance->save();

            SettlementLog::query()->create([
                'settlement_id' => null,
                'driver_id' => $driverId,
                'action' => 'cod_posted',
                'actor_type' => 'system',
                'actor_id' => null,
                'payload' => $meta,
            ]);

            return $entry;
        });
    }

    /**
     * Add a penalty to what the driver owes. Idempotent per [$key].
     * Settled through the normal settlement flow; can push the driver over the COD limit.
     */
    public function postPenalty(int $driverId, float $amount, string $key, ?string $orderId, string $reason): ?DriverCashLedger
    {
        $amount = round($amount, 2);
        if ($amount <= 0 || ! $this->isAvailable() || ! $this->isEnabled()) {
            return null;
        }

        return DB::transaction(function () use ($driverId, $amount, $key, $orderId, $reason) {
            if ($existing = DriverCashLedger::query()->where('idempotency_key', $key)->first()) {
                return $existing;
            }

            $balance = DriverCodBalance::query()->where('driver_id', $driverId)->lockForUpdate()->first()
                ?: $this->balance($driverId);

            $entry = $this->append($balance, $driverId, DriverCashLedger::TYPE_ADJUSTMENT, DriverCashLedger::DIR_INCREASE, $amount, $key, $orderId, ['reason' => $reason], true);
            $this->refreshBlockState($balance);
            $balance->save();

            return $entry;
        });
    }

    /** Block / unblock the driver as the amount owed crosses the shared limit. */
    private function refreshBlockState(DriverCodBalance $balance): void
    {
        $limit = $this->limit();

        if (! $this->blocksOnLimit() || $limit <= 0) {
            $balance->cod_blocked_at = null;

            return;
        }

        $over = (float) $balance->outstanding_amount >= $limit;

        if ($over && ! $balance->cod_blocked_at) {
            $balance->cod_blocked_at = now();
            $this->log((int) $balance->driver_id, 'cod_blocked', $balance, $limit);
        } elseif (! $over && $balance->cod_blocked_at) {
            $balance->cod_blocked_at = null;
            $this->log((int) $balance->driver_id, 'cod_unblocked', $balance, $limit);
        }
    }

    private function log(int $driverId, string $action, DriverCodBalance $balance, float $limit): void
    {
        SettlementLog::query()->create([
            'settlement_id' => null,
            'driver_id' => $driverId,
            'action' => $action,
            'actor_type' => 'system',
            'actor_id' => null,
            'payload' => ['outstanding' => (float) $balance->outstanding_amount, 'limit' => $limit],
        ]);
    }

    /** @param  array<string, mixed>  $meta */
    private function append(
        DriverCodBalance $balance,
        int $driverId,
        string $type,
        string $direction,
        float $amount,
        string $key,
        ?string $orderId,
        array $meta,
        bool $movesOutstanding
    ): DriverCashLedger {
        if ($movesOutstanding) {
            $owed = (float) $balance->outstanding_amount;
            $balance->outstanding_amount = $direction === DriverCashLedger::DIR_INCREASE
                ? round($owed + $amount, 2)
                : round(max(0, $owed - $amount), 2);
        }

        return DriverCashLedger::query()->create([
            'driver_id' => $driverId,
            'courier_order_id' => $orderId,
            'entry_type' => $type,
            'direction' => $direction,
            'amount' => $amount,
            'balance_after' => (float) $balance->outstanding_amount,
            'idempotency_key' => $key,
            'meta' => $meta,
        ]);
    }
}
