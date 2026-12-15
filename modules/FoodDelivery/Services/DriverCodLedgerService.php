<?php

namespace Modules\FoodDelivery\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Base\Constants\Taxi\PaymentType;
use App\Models\Admin\Driver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Driver\Cod\DriverCashLedger;
use App\Models\Driver\Cod\DriverCodBalance;
use Modules\FoodDelivery\Models\FoodOrder;
use App\Models\Driver\Cod\SettlementLog;

/**
 * @group Food-Service-Driver-Cod-Ledger
 *
 * Posts and adjusts driver COD cash ledger entries and outstanding balances.
 */
class DriverCodLedgerService
{
    /**
     * Whether COD settlement tracking is enabled in settings.
     */
    public function isEnabled(): bool
    {
        $raw = get_settings('food_cod_settlement_enabled');
        if ($raw === null || $raw === '') {
            return true;
        }

        return (int) $raw === 1;
    }

    /**
     * Configured maximum COD outstanding before blocking.
     */
    public function outstandingLimit(): float
    {
        return max(0, (float) (get_settings('food_cod_outstanding_limit') ?: 2000));
    }

    /**
     * Whether drivers are blocked when outstanding reaches the limit.
     */
    public function shouldBlockOnLimit(): bool
    {
        return (int) (get_settings('food_cod_block_on_limit') ?? 1) === 1;
    }

    /**
     * Whether wallet auto-deduct against COD outstanding is enabled.
     */
    public function autoWalletDeductEnabled(): bool
    {
        return (int) (get_settings('food_cod_auto_wallet_deduct') ?? 0) === 1;
    }

    /**
     * Whether COD driver earnings should also be credited to wallet.
     */
    public function creditEarningsToWallet(): bool
    {
        return (int) (get_settings('food_cod_credit_earnings_to_wallet') ?? 0) === 1;
    }

    /**
     * Get or create the driver's COD balance row.
     */
    public function getOrCreateBalance(int $driverId): DriverCodBalance
    {
        return DriverCodBalance::query()->firstOrCreate(
            ['driver_id' => $driverId],
            [
                'outstanding_amount' => 0,
                'lifetime_collected' => 0,
                'lifetime_remitted' => 0,
            ]
        );
    }

    /**
     * Current COD outstanding amount for the driver.
     */
    public function outstandingAmount(int $driverId): float
    {
        return round((float) $this->getOrCreateBalance($driverId)->outstanding_amount, 2);
    }

    /**
     * Post remittance liability after a COD delivery (idempotent per order).
     */
    public function postCodDelivery(FoodOrder $order, ?int $driverId = null): ?DriverCashLedger
    {
        if (! $this->isEnabled()) {
            Log::info('COD ledger skipped: settlement disabled', ['order_id' => $order->id]);

            return null;
        }

        if ((int) $order->payment_opt !== PaymentType::CASH) {
            return null;
        }

        $driverId = $this->resolveDriverId($order, $driverId);
        if ($driverId <= 0) {
            Log::warning('COD ledger: missing driver on delivered order', [
                'order_id' => $order->id,
                'request_id' => $order->request_id,
            ]);

            return null;
        }

        $idempotencyKey = 'cod_remit:'.$order->id;
        $existing = DriverCashLedger::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        $total = round((float) $order->total_price, 2);
        $driver = Driver::query()->find($driverId);
        // Retain NET earnings (after food_admin_commission_from_driver), same as prepaid wallet credit.
        $driverShare = app(FoodRequestBillBuilder::class)->netDriverShare($order, $driver);
        $grossDriverShare = round((float) ($order->delivery_fee_driver_amount ?? 0), 2);
        $adminFromDriver = round(max(0, $grossDriverShare - $driverShare), 2);
        $remittance = max(0, round($total - $driverShare, 2));

        if ($remittance <= 0 && $total <= 0) {
            return null;
        }

        return DB::transaction(function () use ($order, $driverId, $total, $driverShare, $grossDriverShare, $adminFromDriver, $remittance, $idempotencyKey) {
            $balance = DriverCodBalance::query()
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->first();

            if (! $balance) {
                $balance = $this->getOrCreateBalance($driverId);
                $balance = DriverCodBalance::query()
                    ->where('id', $balance->id)
                    ->lockForUpdate()
                    ->first();
            }

            if (DriverCashLedger::query()->where('idempotency_key', $idempotencyKey)->exists()) {
                return DriverCashLedger::query()->where('idempotency_key', $idempotencyKey)->first();
            }

            $meta = [
                'total_price' => $total,
                'driver_share' => $driverShare,
                'driver_share_gross' => $grossDriverShare,
                'admin_commission_from_driver' => $adminFromDriver,
                'remittance' => $remittance,
                'store_net_amount' => (float) ($order->store_net_amount ?? 0),
                'admin_commission_amount' => (float) ($order->admin_commission_amount ?? 0),
                'delivery_fee_platform_amount' => (float) ($order->delivery_fee_platform_amount ?? 0),
                'order_no' => $order->order_no,
            ];

            if ($total > 0) {
                $this->appendLedger(
                    $balance,
                    $driverId,
                    DriverCashLedger::TYPE_COD_COLLECTED,
                    DriverCashLedger::DIR_INCREASE,
                    $total,
                    'cod_collected:'.$order->id,
                    [
                        'food_order_id' => $order->id,
                        'request_id' => $order->request_id,
                        'meta' => $meta,
                    ],
                    false
                );
                $balance->lifetime_collected = round((float) $balance->lifetime_collected + $total, 2);
            }

            if ($driverShare > 0) {
                $this->appendLedger(
                    $balance,
                    $driverId,
                    DriverCashLedger::TYPE_EARNING_RETAINED,
                    DriverCashLedger::DIR_DECREASE,
                    $driverShare,
                    'earning_retained:'.$order->id,
                    [
                        'food_order_id' => $order->id,
                        'request_id' => $order->request_id,
                        'meta' => $meta,
                    ],
                    false
                );
            }

            $entry = null;
            if ($remittance > 0) {
                $entry = $this->appendLedger(
                    $balance,
                    $driverId,
                    DriverCashLedger::TYPE_REMITTANCE_DUE,
                    DriverCashLedger::DIR_INCREASE,
                    $remittance,
                    $idempotencyKey,
                    [
                        'food_order_id' => $order->id,
                        'request_id' => $order->request_id,
                        'meta' => $meta,
                    ],
                    true
                );
            }

            $balance->last_cod_at = now();
            $this->refreshBlockState($balance);
            $balance->save();

            if ($this->creditEarningsToWallet() && $driverShare > 0) {
                $this->creditDriverWallet(
                    $driverId,
                    $driverShare,
                    $order,
                    WalletRemarks::TRIP_COMMISSION_FOR_DRIVER
                );
            }

            if ($this->autoWalletDeductEnabled() && $remittance > 0) {
                try {
                    app(DriverCodSettlementService::class)->tryAutoWalletDeduct($driverId);
                } catch (\Throwable $e) {
                    Log::info('COD auto wallet deduct skipped', [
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

    /**
     * Backfill missing COD ledger rows for a driver (orders already delivered).
     */
    public function backfillMissingForDriver(int $driverId, int $limit = 100): int
    {
        if (! $this->isEnabled() || $driverId <= 0) {
            return 0;
        }

        $orders = FoodOrder::query()
            ->where('payment_opt', PaymentType::CASH)
            ->whereNotNull('settlement_finalized_at')
            ->whereIn('status', ['delivered', 'rated'])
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
                Log::warning('COD backfill failed', [
                    'order_id' => $order->id,
                    'driver_id' => $driverId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $count;
    }

    private function resolveDriverId(FoodOrder $order, ?int $preferred = null): int
    {
        if ($preferred && $preferred > 0) {
            return $preferred;
        }

        $order->loadMissing('trip');
        $fromTrip = (int) ($order->trip?->driver_id ?? 0);
        if ($fromTrip > 0) {
            return $fromTrip;
        }

        if ($order->request_id) {
            $fromRequest = (int) (\App\Models\Request\Request::query()
                ->where('id', $order->request_id)
                ->value('driver_id') ?? 0);
            if ($fromRequest > 0) {
                return $fromRequest;
            }
        }

        return 0;
    }

    /**
     * Decrease outstanding (settlement, adjustment, reversal).
     */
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

            $balance = DriverCodBalance::query()
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->first() ?: $this->getOrCreateBalance($driverId);

            if (! $balance->wasRecentlyCreated) {
                $balance = DriverCodBalance::query()
                    ->where('id', $balance->id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $entry = $this->appendLedger(
                $balance,
                $driverId,
                $entryType,
                DriverCashLedger::DIR_DECREASE,
                $amount,
                $idempotencyKey,
                $attrs,
                true
            );

            if (in_array($entryType, [
                DriverCashLedger::TYPE_SETTLEMENT_PAYMENT,
                DriverCashLedger::TYPE_WALLET_OFFSET,
            ], true)) {
                $balance->lifetime_remitted = round((float) $balance->lifetime_remitted + $amount, 2);
                $balance->last_settlement_at = now();
            }

            $this->refreshBlockState($balance);
            $balance->save();

            return $entry;
        });
    }

    /**
     * Increase outstanding (manual adjustment / dispute).
     */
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

            $balance = DriverCodBalance::query()
                ->where('driver_id', $driverId)
                ->lockForUpdate()
                ->first() ?: $this->getOrCreateBalance($driverId);

            if (! $balance->wasRecentlyCreated) {
                $balance = DriverCodBalance::query()
                    ->where('id', $balance->id)
                    ->lockForUpdate()
                    ->firstOrFail();
            }

            $entry = $this->appendLedger(
                $balance,
                $driverId,
                $entryType,
                DriverCashLedger::DIR_INCREASE,
                $amount,
                $idempotencyKey,
                $attrs,
                true
            );

            $this->refreshBlockState($balance);
            $balance->save();

            return $entry;
        });
    }

    /**
     * Reverse a previously posted COD remittance for an order (idempotent).
     */
    public function reverseCodDelivery(FoodOrder $order, string $reason = 'order_reversed'): ?DriverCashLedger
    {
        if (! $this->isEnabled()) {
            return null;
        }

        $remit = DriverCashLedger::query()
            ->where('idempotency_key', 'cod_remit:'.$order->id)
            ->first();

        if (! $remit) {
            return null;
        }

        $key = 'cod_reversal:'.$order->id;
        if (DriverCashLedger::query()->where('idempotency_key', $key)->exists()) {
            return DriverCashLedger::query()->where('idempotency_key', $key)->first();
        }

        return $this->postDecrease(
            (int) $remit->driver_id,
            (float) $remit->amount,
            DriverCashLedger::TYPE_REVERSAL,
            $key,
            [
                'food_order_id' => $order->id,
                'request_id' => $order->request_id,
                'meta' => ['reason' => $reason, 'original_ledger_id' => $remit->id],
            ]
        );
    }

    /**
     * Update cod_blocked_at based on outstanding vs limit and log block/unblock events.
     */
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
                    'payload' => [
                        'outstanding' => (float) $balance->outstanding_amount,
                        'limit' => $limit,
                    ],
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
                'payload' => [
                    'outstanding' => (float) $balance->outstanding_amount,
                    'limit' => $limit,
                ],
            ]);
        }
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
        $outstanding = (float) $balance->outstanding_amount;
        if ($updateOutstanding) {
            if ($direction === DriverCashLedger::DIR_INCREASE) {
                $outstanding = round($outstanding + $amount, 2);
            } else {
                $outstanding = round(max(0, $outstanding - $amount), 2);
            }
            $balance->outstanding_amount = $outstanding;
        }

        return DriverCashLedger::query()->create([
            'driver_id' => $driverId,
            'food_order_id' => $attrs['food_order_id'] ?? null,
            'request_id' => $attrs['request_id'] ?? null,
            'settlement_id' => $attrs['settlement_id'] ?? null,
            'entry_type' => $entryType,
            'direction' => $direction,
            'amount' => $amount,
            'currency' => $attrs['currency'] ?? null,
            'balance_after' => (float) $balance->outstanding_amount,
            'idempotency_key' => $idempotencyKey,
            'meta' => $attrs['meta'] ?? null,
            'created_by' => $attrs['created_by'] ?? null,
        ]);
    }

    private function creditDriverWallet(int $driverId, float $amount, FoodOrder $order, string $remarks): void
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
