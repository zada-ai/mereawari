<?php

namespace Modules\Pharmacy\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Admin\Driver;
use App\Models\Driver\Cod\DriverCashLedger;
use App\Models\Driver\Cod\DriverCodBalance;
use App\Models\Driver\Cod\SettlementLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\FoodDelivery\Services\DriverCodSettlementService;
use Modules\Pharmacy\Enums\PharmacyPaymentMethod;
use Modules\Pharmacy\Models\PharmacyOrder;

/**
 * @group Pharmacy-Service-Driver-Cod-Ledger
 *
 * Posts pharmacy COD deliveries into the shared (core) driver cash ledger — the same
 * ledger/balance tables Food posts into, so a driver has one COD balance platform-wide.
 * Simpler than Food's version: no promo/offer discounts to net out, and driver share is
 * taken directly from delivery_fee_driver_amount rather than a separate bill-builder.
 */
class PharmacyCodLedgerService
{
    public function isEnabled(): bool
    {
        $raw = get_settings('food_cod_settlement_enabled');
        if ($raw === null || $raw === '') {
            return true;
        }

        return (int) $raw === 1;
    }

    public function getOrCreateBalance(int $driverId): DriverCodBalance
    {
        return DriverCodBalance::query()->firstOrCreate(
            ['driver_id' => $driverId],
            ['outstanding_amount' => 0, 'lifetime_collected' => 0, 'lifetime_remitted' => 0]
        );
    }

    public function outstandingAmount(int $driverId): float
    {
        return round((float) $this->getOrCreateBalance($driverId)->outstanding_amount, 2);
    }

    public function outstandingLimit(): float
    {
        return max(0, (float) (get_settings('food_cod_outstanding_limit') ?: 2000));
    }

    public function shouldBlockOnLimit(): bool
    {
        return (int) (get_settings('food_cod_block_on_limit') ?? 1) === 1;
    }

    /** Whether wallet auto-deduct against COD outstanding is enabled (shared platform setting). */
    public function autoWalletDeductEnabled(): bool
    {
        return (int) (get_settings('food_cod_auto_wallet_deduct') ?? 0) === 1;
    }

    /** Whether COD driver earnings should also be credited to wallet (shared platform setting). */
    public function creditEarningsToWallet(): bool
    {
        return (int) (get_settings('food_cod_credit_earnings_to_wallet') ?? 0) === 1;
    }

    /**
     * COD eligibility snapshot — shared driver balance, same semantics as Food's.
     *
     * @return array{status: string, outstanding_amount: float, limit: float, blocked: bool, can_accept_cod: bool, message: string|null}
     */
    public function status(int $driverId): array
    {
        if (! $this->isEnabled()) {
            return ['status' => 'allowed', 'outstanding_amount' => 0.0, 'limit' => $this->outstandingLimit(), 'blocked' => false, 'can_accept_cod' => true, 'message' => null];
        }

        $balance = $this->getOrCreateBalance($driverId);
        $outstanding = round((float) $balance->outstanding_amount, 2);
        $limit = $this->outstandingLimit();
        $blocked = $this->shouldBlockOnLimit() && $limit > 0 && ($balance->cod_blocked_at !== null || $outstanding >= $limit);

        $status = 'allowed';
        $message = null;
        if ($blocked) {
            $status = 'blocked';
            $message = sprintf('COD blocked: outstanding %s exceeds limit %s. Settle cash with admin to continue.', number_format($outstanding, 2, '.', ''), number_format($limit, 2, '.', ''));
        } elseif ($limit > 0 && $outstanding >= ($limit * 0.7)) {
            $status = 'warning';
            $message = sprintf('COD outstanding is high (%s / %s). Please settle soon.', number_format($outstanding, 2, '.', ''), number_format($limit, 2, '.', ''));
        }

        return ['status' => $status, 'outstanding_amount' => $outstanding, 'limit' => $limit, 'blocked' => $blocked, 'can_accept_cod' => ! $blocked, 'message' => $message];
    }

    /** Post remittance liability after a COD pharmacy delivery (idempotent per order). */
    public function postCodDelivery(PharmacyOrder $order, ?int $driverId = null): ?DriverCashLedger
    {
        if (! $this->isEnabled() || $order->payment_method !== PharmacyPaymentMethod::Cash) {
            return null;
        }

        $driverId = $this->resolveDriverId($order, $driverId);
        if ($driverId <= 0) {
            Log::warning('Pharmacy COD ledger: missing driver on delivered order', ['order_id' => $order->id]);

            return null;
        }

        $idempotencyKey = 'cod_remit:pharmacy:'.$order->id;
        $existing = DriverCashLedger::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        $total = round((float) $order->total_price, 2);
        $commissionPct = (float) (get_settings('pharmacy_admin_commission_from_driver') ?: 0);
        $grossDriverShare = round((float) ($order->delivery_fee_driver_amount ?? 0), 2);
        $driverShare = round(max(0, $grossDriverShare - ($grossDriverShare * $commissionPct / 100)), 2);
        $remittance = max(0, round($total - $driverShare, 2));

        if ($remittance <= 0 && $total <= 0) {
            return null;
        }

        return DB::transaction(function () use ($order, $driverId, $total, $driverShare, $remittance, $idempotencyKey) {
            $balance = DriverCodBalance::query()->where('driver_id', $driverId)->lockForUpdate()->first()
                ?: $this->getOrCreateBalance($driverId);

            if (DriverCashLedger::query()->where('idempotency_key', $idempotencyKey)->exists()) {
                return DriverCashLedger::query()->where('idempotency_key', $idempotencyKey)->first();
            }

            $meta = [
                'total_price' => $total,
                'driver_share' => $driverShare,
                'remittance' => $remittance,
                'order_no' => $order->order_no,
            ];

            if ($total > 0) {
                $this->appendLedger($balance, $driverId, DriverCashLedger::TYPE_COD_COLLECTED, DriverCashLedger::DIR_INCREASE, $total, 'cod_collected:pharmacy:'.$order->id, ['pharmacy_order_id' => $order->id, 'request_id' => $order->request_id, 'meta' => $meta], false);
                $balance->lifetime_collected = round((float) $balance->lifetime_collected + $total, 2);
            }

            if ($driverShare > 0) {
                $this->appendLedger($balance, $driverId, DriverCashLedger::TYPE_EARNING_RETAINED, DriverCashLedger::DIR_DECREASE, $driverShare, 'earning_retained:pharmacy:'.$order->id, ['pharmacy_order_id' => $order->id, 'request_id' => $order->request_id, 'meta' => $meta], false);
            }

            $entry = null;
            if ($remittance > 0) {
                $entry = $this->appendLedger($balance, $driverId, DriverCashLedger::TYPE_REMITTANCE_DUE, DriverCashLedger::DIR_INCREASE, $remittance, $idempotencyKey, ['pharmacy_order_id' => $order->id, 'request_id' => $order->request_id, 'meta' => $meta], true);
            }

            $balance->last_cod_at = now();
            $this->refreshBlockState($balance);
            $balance->save();

            if ($this->creditEarningsToWallet() && $driverShare > 0) {
                $this->creditDriverWallet($driverId, $driverShare, $order, WalletRemarks::TRIP_COMMISSION_FOR_DRIVER);
            }

            if ($this->autoWalletDeductEnabled() && $remittance > 0) {
                try {
                    app(DriverCodSettlementService::class)->tryAutoWalletDeduct($driverId);
                } catch (\Throwable $e) {
                    Log::info('Pharmacy COD auto wallet deduct skipped', [
                        'driver_id' => $driverId,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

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

    /** Backfill missing COD ledger rows for a driver (orders already delivered but never posted). */
    public function backfillMissingForDriver(int $driverId, int $limit = 100): int
    {
        if (! $this->isEnabled() || $driverId <= 0) {
            return 0;
        }

        $orders = PharmacyOrder::query()
            ->where('payment_method', PharmacyPaymentMethod::Cash)
            ->whereNotNull('settlement_finalized_at')
            ->whereHas('trip', fn ($q) => $q->where('driver_id', $driverId))
            ->whereDoesntHave('cashLedgerRemittance')
            ->latest('settlement_finalized_at')
            ->limit($limit)
            ->get();

        $count = 0;
        foreach ($orders as $order) {
            try {
                if ($this->postCodDelivery($order, $driverId)) {
                    $count++;
                }
            } catch (\Throwable $e) {
                Log::warning('Pharmacy COD backfill failed', [
                    'order_id' => $order->id,
                    'driver_id' => $driverId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $count;
    }

    /** Decrease outstanding (settlement, adjustment, reversal). */
    public function postDecrease(
        int $driverId,
        float $amount,
        string $entryType,
        string $idempotencyKey,
        array $attrs = []
    ): DriverCashLedger {
        $amount = round(max(0, $amount), 2);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Amount must be greater than zero.');
        }

        return DB::transaction(function () use ($driverId, $amount, $entryType, $idempotencyKey, $attrs) {
            $existing = DriverCashLedger::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }

            $balance = DriverCodBalance::query()->where('driver_id', $driverId)->lockForUpdate()->first()
                ?: $this->getOrCreateBalance($driverId);

            if (! $balance->wasRecentlyCreated) {
                $balance = DriverCodBalance::query()->where('id', $balance->id)->lockForUpdate()->firstOrFail();
            }

            $entry = $this->appendLedger($balance, $driverId, $entryType, DriverCashLedger::DIR_DECREASE, $amount, $idempotencyKey, $attrs, true);

            if (in_array($entryType, [DriverCashLedger::TYPE_SETTLEMENT_PAYMENT, DriverCashLedger::TYPE_WALLET_OFFSET], true)) {
                $balance->lifetime_remitted = round((float) $balance->lifetime_remitted + $amount, 2);
                $balance->last_settlement_at = now();
            }

            $this->refreshBlockState($balance);
            $balance->save();

            return $entry;
        });
    }

    /** Increase outstanding (manual adjustment / dispute). */
    public function postIncrease(
        int $driverId,
        float $amount,
        string $entryType,
        string $idempotencyKey,
        array $attrs = []
    ): DriverCashLedger {
        $amount = round(max(0, $amount), 2);
        if ($amount <= 0) {
            throw new \InvalidArgumentException('Amount must be greater than zero.');
        }

        return DB::transaction(function () use ($driverId, $amount, $entryType, $idempotencyKey, $attrs) {
            $existing = DriverCashLedger::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }

            $balance = DriverCodBalance::query()->where('driver_id', $driverId)->lockForUpdate()->first()
                ?: $this->getOrCreateBalance($driverId);

            if (! $balance->wasRecentlyCreated) {
                $balance = DriverCodBalance::query()->where('id', $balance->id)->lockForUpdate()->firstOrFail();
            }

            $entry = $this->appendLedger($balance, $driverId, $entryType, DriverCashLedger::DIR_INCREASE, $amount, $idempotencyKey, $attrs, true);

            $this->refreshBlockState($balance);
            $balance->save();

            return $entry;
        });
    }

    /** Reverse a previously posted COD remittance for an order (idempotent). */
    public function reverseCodDelivery(PharmacyOrder $order, string $reason = 'order_reversed'): ?DriverCashLedger
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $remit = DriverCashLedger::query()->where('idempotency_key', 'cod_remit:pharmacy:'.$order->id)->first();
        if (! $remit) {
            return null;
        }

        $key = 'cod_reversal:pharmacy:'.$order->id;
        if (DriverCashLedger::query()->where('idempotency_key', $key)->exists()) {
            return DriverCashLedger::query()->where('idempotency_key', $key)->first();
        }

        return $this->postDecrease(
            (int) $remit->driver_id,
            (float) $remit->amount,
            DriverCashLedger::TYPE_REVERSAL,
            $key,
            [
                'pharmacy_order_id' => $order->id,
                'request_id' => $order->request_id,
                'meta' => ['reason' => $reason, 'original_ledger_id' => $remit->id],
            ]
        );
    }

    /** Update cod_blocked_at based on outstanding vs limit and log block/unblock events. */
    public function refreshBlockState(DriverCodBalance $balance): void
    {
        if (! $this->shouldBlockOnLimit()) {
            $balance->cod_blocked_at = null;

            return;
        }

        $limit = $this->outstandingLimit();
        if ($limit <= 0) {
            $balance->cod_blocked_at = null;

            return;
        }

        if ((float) $balance->outstanding_amount >= $limit) {
            if (! $balance->cod_blocked_at) {
                $balance->cod_blocked_at = now();
                SettlementLog::query()->create([
                    'settlement_id' => null,
                    'driver_id' => (int) $balance->driver_id,
                    'action' => 'cod_blocked',
                    'actor_type' => 'system',
                    'actor_id' => null,
                    'payload' => ['outstanding' => (float) $balance->outstanding_amount, 'limit' => $limit],
                ]);
            }
        } elseif ($balance->cod_blocked_at) {
            $balance->cod_blocked_at = null;
            SettlementLog::query()->create([
                'settlement_id' => null,
                'driver_id' => (int) $balance->driver_id,
                'action' => 'cod_unblocked',
                'actor_type' => 'system',
                'actor_id' => null,
                'payload' => ['outstanding' => (float) $balance->outstanding_amount, 'limit' => $limit],
            ]);
        }
    }

    private function resolveDriverId(PharmacyOrder $order, ?int $preferred = null): int
    {
        if ($preferred && $preferred > 0) {
            return $preferred;
        }

        $order->loadMissing('trip');

        return (int) ($order->trip?->driver_id ?? 0);
    }

    private function appendLedger(
        DriverCodBalance $balance,
        int $driverId,
        string $entryType,
        string $direction,
        float $amount,
        string $idempotencyKey,
        array $attrs,
        bool $updateOutstanding
    ): DriverCashLedger {
        if ($updateOutstanding) {
            $outstanding = (float) $balance->outstanding_amount;
            $outstanding = $direction === DriverCashLedger::DIR_INCREASE
                ? round($outstanding + $amount, 2)
                : round(max(0, $outstanding - $amount), 2);
            $balance->outstanding_amount = $outstanding;
        }

        return DriverCashLedger::query()->create([
            'driver_id' => $driverId,
            'pharmacy_order_id' => $attrs['pharmacy_order_id'] ?? null,
            'request_id' => $attrs['request_id'] ?? null,
            'settlement_id' => $attrs['settlement_id'] ?? null,
            'entry_type' => $entryType,
            'direction' => $direction,
            'amount' => $amount,
            'balance_after' => (float) $balance->outstanding_amount,
            'idempotency_key' => $idempotencyKey,
            'meta' => $attrs['meta'] ?? null,
            'created_by' => $attrs['created_by'] ?? null,
        ]);
    }

    private function creditDriverWallet(int $driverId, float $amount, PharmacyOrder $order, string $remarks): void
    {
        $driver = Driver::query()->find($driverId);
        if (! $driver) {
            return;
        }

        $wallet = $driver->driverWallet;
        if (! $wallet) {
            $wallet = $driver->driverWallet()->create([
                'amount_added' => 0,
                'amount_balance' => 0,
                'amount_spent' => 0,
            ]);
        }

        $wallet->amount_added = round((float) $wallet->amount_added + $amount, 2);
        $wallet->amount_balance = round((float) $wallet->amount_balance + $amount, 2);
        $wallet->save();

        $driver->driverWalletHistory()->create([
            'amount' => $amount,
            'transaction_id' => $order->id,
            'remarks' => $remarks,
            'request_id' => $order->request_id,
            'is_credit' => true,
        ]);
    }
}
