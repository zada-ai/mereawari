<?php

namespace Modules\FoodDelivery\Services;

use App\Base\Constants\Masters\WalletRemarks;
use App\Models\Admin\Driver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Models\Driver\Cod\DriverCashLedger;
use App\Models\Driver\Cod\DriverCodBalance;
use App\Models\Driver\Cod\DriverSettlement;
use App\Models\Driver\Cod\SettlementAdjustment;
use App\Models\Driver\Cod\SettlementLog;
use App\Models\Driver\Cod\SettlementTransaction;

/**
 * @group Food-Service-Driver-Cod-Settlement
 *
 * Driver and admin COD settlement requests, approvals, wallet offsets, and dashboards.
 */
class DriverCodSettlementService
{
    /**
     * DriverCodSettlementService constructor.
     *
     * @param  DriverCodLedgerService  $ledger
     */
    public function __construct(
        private readonly DriverCodLedgerService $ledger,
    ) {
    }

    /**
     * Driver submits a COD settlement request (or wallet adjust when method is wallet).
     */
    public function submitRequest(
        int $driverId,
        float $amount,
        string $method,
        ?string $notes = null,
        ?string $externalRef = null,
        ?string $idempotencyKey = null,
        ?string $attachmentPath = null
    ): DriverSettlement {
        $amount = round(max(0, $amount), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Settlement amount must be greater than zero.']);
        }

        $allowed = [
            DriverSettlement::METHOD_CASH_OFFICE,
            DriverSettlement::METHOD_BANK_TRANSFER,
            DriverSettlement::METHOD_UPI,
            DriverSettlement::METHOD_WALLET_ADJUST,
        ];
        if (! in_array($method, $allowed, true)) {
            throw ValidationException::withMessages(['method' => 'Invalid settlement method.']);
        }

        $outstanding = $this->ledger->outstandingAmount($driverId);
        if ($amount > $outstanding + 0.009) {
            throw ValidationException::withMessages([
                'amount' => sprintf('Amount exceeds outstanding balance of %s.', number_format($outstanding, 2, '.', '')),
            ]);
        }

        $idempotencyKey = $idempotencyKey ?: ('drv-settle-'.$driverId.'-'.Str::uuid());

        $existing = DriverSettlement::query()->where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        if ($method === DriverSettlement::METHOD_WALLET_ADJUST) {
            return $this->walletOffset($driverId, $amount, null, $notes, $idempotencyKey);
        }

        return DB::transaction(function () use ($driverId, $amount, $method, $notes, $externalRef, $idempotencyKey, $attachmentPath) {
            $settlement = DriverSettlement::query()->create([
                'reference_no' => $this->nextReference(),
                'driver_id' => $driverId,
                'amount' => $amount,
                'method' => $method,
                'status' => DriverSettlement::STATUS_PENDING,
                'submitted_at' => now(),
                'driver_notes' => $notes,
                'external_ref' => $externalRef,
                'attachment_path' => $attachmentPath,
                'idempotency_key' => $idempotencyKey,
            ]);

            SettlementTransaction::query()->create([
                'settlement_id' => $settlement->id,
                'amount' => $amount,
                'method' => $method,
                'external_ref' => $externalRef,
            ]);

            SettlementLog::query()->create([
                'settlement_id' => $settlement->id,
                'driver_id' => $driverId,
                'action' => 'submitted',
                'actor_type' => 'driver',
                'actor_id' => $driverId,
                'payload' => ['amount' => $amount, 'method' => $method],
            ]);

            return $settlement;
        });
    }

    /**
     * Cancel a pending settlement request owned by the driver.
     */
    public function cancelRequest(DriverSettlement $settlement, int $driverId): DriverSettlement
    {
        if ((int) $settlement->driver_id !== $driverId) {
            abort(403, 'Not allowed.');
        }

        if ($settlement->status !== DriverSettlement::STATUS_PENDING) {
            throw ValidationException::withMessages(['status' => 'Only pending settlements can be cancelled.']);
        }

        $settlement->update(['status' => DriverSettlement::STATUS_CANCELLED]);
        SettlementLog::query()->create([
            'settlement_id' => $settlement->id,
            'driver_id' => $driverId,
            'action' => 'cancelled',
            'actor_type' => 'driver',
            'actor_id' => $driverId,
            'payload' => [],
        ]);

        return $settlement->fresh();
    }

    /**
     * Admin approves a pending settlement and decreases COD outstanding.
     */
    public function approve(DriverSettlement $settlement, ?int $adminId = null, ?string $notes = null): DriverSettlement
    {
        if ($settlement->status !== DriverSettlement::STATUS_PENDING) {
            throw ValidationException::withMessages(['status' => 'Only pending settlements can be approved.']);
        }

        return DB::transaction(function () use ($settlement, $adminId, $notes) {
            $locked = DriverSettlement::query()->where('id', $settlement->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== DriverSettlement::STATUS_PENDING) {
                throw ValidationException::withMessages(['status' => 'Settlement already processed.']);
            }

            $this->ledger->postDecrease(
                (int) $locked->driver_id,
                (float) $locked->amount,
                DriverCashLedger::TYPE_SETTLEMENT_PAYMENT,
                'settle_pay:'.$locked->id,
                [
                    'settlement_id' => $locked->id,
                    'created_by' => $adminId,
                    'meta' => ['method' => $locked->method, 'reference_no' => $locked->reference_no],
                ]
            );

            $locked->update([
                'status' => DriverSettlement::STATUS_APPROVED,
                'paid_at' => now(),
                'verified_by' => $adminId,
                'verified_at' => now(),
                'admin_notes' => $notes ?: $locked->admin_notes,
            ]);

            SettlementLog::query()->create([
                'settlement_id' => $locked->id,
                'driver_id' => (int) $locked->driver_id,
                'action' => 'approved',
                'actor_type' => 'admin',
                'actor_id' => $adminId,
                'payload' => ['amount' => (float) $locked->amount],
            ]);

            return $locked->fresh();
        });
    }

    /**
     * Admin rejects a pending settlement request.
     */
    public function reject(DriverSettlement $settlement, string $reason, ?int $adminId = null): DriverSettlement
    {
        if ($settlement->status !== DriverSettlement::STATUS_PENDING) {
            throw ValidationException::withMessages(['status' => 'Only pending settlements can be rejected.']);
        }

        $settlement->update([
            'status' => DriverSettlement::STATUS_REJECTED,
            'rejected_reason' => $reason,
            'verified_by' => $adminId,
            'verified_at' => now(),
        ]);

        SettlementLog::query()->create([
            'settlement_id' => $settlement->id,
            'driver_id' => (int) $settlement->driver_id,
            'action' => 'rejected',
            'actor_type' => 'admin',
            'actor_id' => $adminId,
            'payload' => ['reason' => $reason],
        ]);

        return $settlement->fresh();
    }

    /**
     * Admin marks cash/UPI/bank as paid immediately (supports partial).
     */
    public function markPaid(
        int $driverId,
        float $amount,
        string $method,
        ?int $adminId = null,
        ?string $notes = null,
        ?string $externalRef = null,
        ?string $attachmentPath = null,
        ?string $idempotencyKey = null
    ): DriverSettlement {
        $amount = round(max(0, $amount), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Amount must be greater than zero.']);
        }

        $outstanding = $this->ledger->outstandingAmount($driverId);
        if ($amount > $outstanding + 0.009) {
            throw ValidationException::withMessages([
                'amount' => sprintf('Amount exceeds outstanding balance of %s.', number_format($outstanding, 2, '.', '')),
            ]);
        }

        $idempotencyKey = $idempotencyKey ?: ('admin-mark-'.$driverId.'-'.Str::uuid());

        return DB::transaction(function () use ($driverId, $amount, $method, $adminId, $notes, $externalRef, $attachmentPath, $idempotencyKey) {
            $existing = DriverSettlement::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }

            $settlement = DriverSettlement::query()->create([
                'reference_no' => $this->nextReference(),
                'driver_id' => $driverId,
                'amount' => $amount,
                'method' => $method,
                'status' => DriverSettlement::STATUS_APPROVED,
                'submitted_at' => now(),
                'paid_at' => now(),
                'verified_by' => $adminId,
                'verified_at' => now(),
                'admin_notes' => $notes,
                'external_ref' => $externalRef,
                'attachment_path' => $attachmentPath,
                'idempotency_key' => $idempotencyKey,
            ]);

            SettlementTransaction::query()->create([
                'settlement_id' => $settlement->id,
                'amount' => $amount,
                'method' => $method,
                'external_ref' => $externalRef,
            ]);

            $this->ledger->postDecrease(
                $driverId,
                $amount,
                DriverCashLedger::TYPE_SETTLEMENT_PAYMENT,
                'settle_pay:'.$settlement->id,
                [
                    'settlement_id' => $settlement->id,
                    'created_by' => $adminId,
                    'meta' => ['method' => $method, 'reference_no' => $settlement->reference_no],
                ]
            );

            SettlementLog::query()->create([
                'settlement_id' => $settlement->id,
                'driver_id' => $driverId,
                'action' => 'mark_paid',
                'actor_type' => 'admin',
                'actor_id' => $adminId,
                'payload' => ['amount' => $amount, 'method' => $method],
            ]);

            return $settlement;
        });
    }

    /**
     * Admin adjustment that increases or decreases COD outstanding.
     */
    public function adjust(
        int $driverId,
        float $amount,
        string $reasonCode,
        ?string $notes = null,
        ?int $adminId = null,
        bool $increasePayable = false
    ): SettlementAdjustment {
        $amount = round(abs($amount), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Adjustment amount must be greater than zero.']);
        }

        return DB::transaction(function () use ($driverId, $amount, $reasonCode, $notes, $adminId, $increasePayable) {
            $key = 'adjust:'.$driverId.':'.Str::uuid();
            if ($increasePayable) {
                $ledger = $this->ledger->postIncrease(
                    $driverId,
                    $amount,
                    DriverCashLedger::TYPE_ADJUSTMENT,
                    $key,
                    ['created_by' => $adminId, 'meta' => ['reason_code' => $reasonCode, 'notes' => $notes]]
                );
            } else {
                $ledger = $this->ledger->postDecrease(
                    $driverId,
                    $amount,
                    DriverCashLedger::TYPE_ADJUSTMENT,
                    $key,
                    ['created_by' => $adminId, 'meta' => ['reason_code' => $reasonCode, 'notes' => $notes]]
                );
            }

            $adjustment = SettlementAdjustment::query()->create([
                'driver_id' => $driverId,
                'amount' => $increasePayable ? $amount : -$amount,
                'reason_code' => $reasonCode,
                'notes' => $notes,
                'created_by' => $adminId,
                'ledger_id' => $ledger->id,
            ]);

            SettlementLog::query()->create([
                'settlement_id' => null,
                'driver_id' => $driverId,
                'action' => 'adjustment',
                'actor_type' => 'admin',
                'actor_id' => $adminId,
                'payload' => [
                    'amount' => $adjustment->amount,
                    'reason_code' => $reasonCode,
                ],
            ]);

            return $adjustment;
        });
    }

    /**
     * Offset COD outstanding by deducting from the driver's wallet.
     */
    public function walletOffset(
        int $driverId,
        float $amount,
        ?int $adminId = null,
        ?string $notes = null,
        ?string $idempotencyKey = null
    ): DriverSettlement {
        $amount = round(max(0, $amount), 2);
        if ($amount <= 0) {
            throw ValidationException::withMessages(['amount' => 'Amount must be greater than zero.']);
        }

        $outstanding = $this->ledger->outstandingAmount($driverId);
        if ($amount > $outstanding + 0.009) {
            throw ValidationException::withMessages([
                'amount' => sprintf('Amount exceeds outstanding balance of %s.', number_format($outstanding, 2, '.', '')),
            ]);
        }

        $driver = Driver::query()->findOrFail($driverId);
        $wallet = $driver->driverWallet;
        if (! $wallet) {
            throw ValidationException::withMessages(['amount' => 'Driver wallet not found.']);
        }

        $balance = (float) $wallet->amount_balance;
        if ($balance + 0.009 < $amount) {
            throw ValidationException::withMessages([
                'amount' => sprintf('Insufficient wallet balance (%s).', number_format($balance, 2, '.', '')),
            ]);
        }

        $idempotencyKey = $idempotencyKey ?: ('wallet-offset-'.$driverId.'-'.Str::uuid());

        return DB::transaction(function () use ($driver, $wallet, $driverId, $amount, $adminId, $notes, $idempotencyKey) {
            $existing = DriverSettlement::query()->where('idempotency_key', $idempotencyKey)->first();
            if ($existing) {
                return $existing;
            }

            $wallet->amount_balance = round((float) $wallet->amount_balance - $amount, 2);
            $wallet->amount_spent = round((float) $wallet->amount_spent + $amount, 2);
            $wallet->save();

            $driver->driverWalletHistory()->create([
                'amount' => $amount,
                'transaction_id' => $idempotencyKey,
                'remarks' => WalletRemarks::FOOD_COD_SETTLEMENT,
                'request_id' => null,
                'is_credit' => false,
            ]);

            $settlement = DriverSettlement::query()->create([
                'reference_no' => $this->nextReference(),
                'driver_id' => $driverId,
                'amount' => $amount,
                'method' => DriverSettlement::METHOD_WALLET_ADJUST,
                'status' => DriverSettlement::STATUS_APPROVED,
                'submitted_at' => now(),
                'paid_at' => now(),
                'verified_by' => $adminId,
                'verified_at' => now(),
                'admin_notes' => $notes,
                'idempotency_key' => $idempotencyKey,
            ]);

            $this->ledger->postDecrease(
                $driverId,
                $amount,
                DriverCashLedger::TYPE_WALLET_OFFSET,
                'wallet_offset:'.$settlement->id,
                [
                    'settlement_id' => $settlement->id,
                    'created_by' => $adminId,
                    'meta' => ['notes' => $notes],
                ]
            );

            SettlementLog::query()->create([
                'settlement_id' => $settlement->id,
                'driver_id' => $driverId,
                'action' => 'wallet_offset',
                'actor_type' => $adminId ? 'admin' : 'driver',
                'actor_id' => $adminId ?: $driverId,
                'payload' => ['amount' => $amount],
            ]);

            return $settlement;
        });
    }

    /**
     * Attempt automatic wallet deduct against COD outstanding when enabled.
     */
    public function tryAutoWalletDeduct(int $driverId): ?DriverSettlement
    {
        if (! $this->ledger->autoWalletDeductEnabled()) {
            return null;
        }

        $outstanding = $this->ledger->outstandingAmount($driverId);
        if ($outstanding <= 0) {
            return null;
        }

        $driver = Driver::query()->find($driverId);
        $wallet = $driver?->driverWallet;
        if (! $wallet) {
            return null;
        }

        $available = (float) $wallet->amount_balance;
        if ($available <= 0) {
            return null;
        }

        $amount = min($outstanding, $available);
        if ($amount < 1) {
            return null;
        }

        return $this->walletOffset(
            $driverId,
            $amount,
            null,
            'Auto wallet deduct against COD outstanding',
            'auto-wallet-'.$driverId.'-'.now()->format('YmdHis')
        );
    }

    /**
     * Driver COD dashboard stats (outstanding, collections, eligibility, wallet).
     *
     * @return array<string, mixed>
     */
    public function driverDashboard(int $driverId): array
    {
        // Repair any delivered COD orders that missed ledger posting.
        $this->ledger->backfillMissingForDriver($driverId);

        $balance = $this->ledger->getOrCreateBalance($driverId);
        $driver = Driver::query()->with(['driverWallet', 'serviceLocation', 'user.countryDetail'])->find($driverId);

        $todayStart = now()->startOfDay();
        $weekStart = now()->startOfWeek();

        $todayCollected = (float) DriverCashLedger::query()
            ->where('driver_id', $driverId)
            ->where('entry_type', DriverCashLedger::TYPE_COD_COLLECTED)
            ->where('created_at', '>=', $todayStart)
            ->sum('amount');

        $weekCollected = (float) DriverCashLedger::query()
            ->where('driver_id', $driverId)
            ->where('entry_type', DriverCashLedger::TYPE_COD_COLLECTED)
            ->where('created_at', '>=', $weekStart)
            ->sum('amount');

        $todayRemit = (float) DriverCashLedger::query()
            ->where('driver_id', $driverId)
            ->where('entry_type', DriverCashLedger::TYPE_REMITTANCE_DUE)
            ->where('created_at', '>=', $todayStart)
            ->sum('amount');

        $weekRemit = (float) DriverCashLedger::query()
            ->where('driver_id', $driverId)
            ->where('entry_type', DriverCashLedger::TYPE_REMITTANCE_DUE)
            ->where('created_at', '>=', $weekStart)
            ->sum('amount');

        $todayOrders = (int) DriverCashLedger::query()
            ->where('driver_id', $driverId)
            ->where('entry_type', DriverCashLedger::TYPE_REMITTANCE_DUE)
            ->where('created_at', '>=', $todayStart)
            ->count();

        $pendingCount = DriverSettlement::query()
            ->where('driver_id', $driverId)
            ->where('status', DriverSettlement::STATUS_PENDING)
            ->count();

        $lastSettlement = DriverSettlement::query()
            ->where('driver_id', $driverId)
            ->where('status', DriverSettlement::STATUS_APPROVED)
            ->latest('paid_at')
            ->first();

        $eligibility = app(DriverCodEligibilityService::class)->status($driverId);
        $limit = $this->ledger->outstandingLimit();
        $outstanding = round((float) $balance->outstanding_amount, 2);
        $utilization = $limit > 0 ? min(1, $outstanding / $limit) : 0;

        $timezone = auth()->user()?->timezone ?: config('app.timezone');
        $lastSettlementAt = $balance->last_settlement_at ?? $lastSettlement?->paid_at;
        $currencySymbol = $driver?->user?->countryDetail?->currency_symbol
            ?? $driver?->serviceLocation?->currency_symbol
            ?? get_settings('currency_symbol')
            ?? '';

        return [
            'outstanding_amount' => $outstanding,
            'amount_payable' => $outstanding,
            'cod_collected_today' => round($todayCollected, 2),
            'cod_collected_week' => round($weekCollected, 2),
            'remittance_due_today' => round($todayRemit, 2),
            'remittance_due_week' => round($weekRemit, 2),
            'cod_orders_today' => $todayOrders,
            'lifetime_collected' => round((float) $balance->lifetime_collected, 2),
            'lifetime_remitted' => round((float) $balance->lifetime_remitted, 2),
            'pending_settlements' => $pendingCount,
            'currency_symbol' => $currencySymbol,
            'last_settlement_at' => $lastSettlementAt
                ? get_converted_time($lastSettlementAt, $timezone)
                : null,
            'converted_last_settlement_at' => $lastSettlementAt
                ? get_converted_time($lastSettlementAt, $timezone)
                : null,
            'last_settlement' => $lastSettlement ? [
                'id' => $lastSettlement->id,
                'reference_no' => $lastSettlement->reference_no,
                'amount' => (float) $lastSettlement->amount,
                'method' => $lastSettlement->method,
                'paid_at' => $lastSettlement->paid_at
                    ? get_converted_time($lastSettlement->paid_at, $timezone)
                    : null,
                'converted_paid_at' => $lastSettlement->paid_at
                    ? get_converted_time($lastSettlement->paid_at, $timezone)
                    : null,
            ] : null,
            'wallet_balance' => round((float) ($driver?->driverWallet?->amount_balance ?? 0), 2),
            'cod_blocked' => (bool) $balance->cod_blocked_at,
            'cod_blocked_at' => $balance->cod_blocked_at
                ? get_converted_time($balance->cod_blocked_at, $timezone)
                : null,
            'outstanding_limit' => $limit,
            'limit_utilization' => round($utilization, 4),
            'eligibility' => $eligibility,
            'settlement_enabled' => $this->ledger->isEnabled(),
        ];
    }

    /**
     * Admin COD overview totals (collected, pending, blocked, overdue).
     *
     * @return array<string, mixed>
     */
    public function adminDashboardStats(): array
    {
        $totalOutstanding = (float) DriverCodBalance::query()->sum('outstanding_amount');
        $totalCollected = (float) DriverCodBalance::query()->sum('lifetime_collected');
        $totalRemitted = (float) DriverCodBalance::query()->sum('lifetime_remitted');
        $driversWithBalance = DriverCodBalance::query()->where('outstanding_amount', '>', 0)->count();
        $blockedDrivers = DriverCodBalance::query()->whereNotNull('cod_blocked_at')->count();
        $limit = $this->ledger->outstandingLimit();
        $overdueDrivers = DriverCodBalance::query()
            ->where('outstanding_amount', '>', 0)
            ->when($limit > 0, fn ($q) => $q->where('outstanding_amount', '>=', $limit * 0.5))
            ->where(function ($q) {
                $q->whereNull('last_settlement_at')
                    ->orWhere('last_settlement_at', '<', now()->subDays(7));
            })
            ->count();
        $pendingRequests = DriverSettlement::query()
            ->where('status', DriverSettlement::STATUS_PENDING)
            ->count();

        return [
            'total_cod_collected' => round($totalCollected, 2),
            'total_pending' => round($totalOutstanding, 2),
            'total_remitted' => round($totalRemitted, 2),
            'drivers_with_outstanding' => $driversWithBalance,
            'overdue_drivers' => $overdueDrivers,
            'blocked_drivers' => $blockedDrivers,
            'pending_settlement_requests' => $pendingRequests,
            'outstanding_limit' => $limit,
            'cod_store_float' => $this->codStoreFloatEstimate(),
            'currency_symbol' => get_settings('currency_symbol') ?: '',
        ];
    }

    /**
     * Estimate store net still unpaid on settled COD orders (platform float).
     */
    public function codStoreFloatEstimate(): float
    {
        // COD store net still unpaid to restaurant while remittance may be outstanding with drivers.
        return round((float) DB::table('food_orders')
            ->where('payment_opt', 1)
            ->whereNotNull('settlement_finalized_at')
            ->whereNull('food_store_payout_id')
            ->sum('store_net_amount'), 2);
    }

    /**
     * Build COD report row arrays for pending balances, paid settlements, or all settlements.
     *
     * @return list<array<string, mixed>>
     */
    public function reportRows(string $type, string $from = '', string $to = ''): array
    {
        if ($type === 'settlements') {
            $query = DriverSettlement::query()->with('driver:id,name,mobile')->latest();
            if ($from !== '') {
                $query->whereDate('created_at', '>=', $from);
            }
            if ($to !== '') {
                $query->whereDate('created_at', '<=', $to);
            }

            return $query->limit(5000)->get()->map(fn (DriverSettlement $s) => [
                'reference_no' => $s->reference_no,
                'driver_id' => $s->driver_id,
                'driver_name' => $s->driver?->name,
                'amount' => (float) $s->amount,
                'method' => $s->method,
                'status' => $s->status,
                'paid_at' => $s->paid_at?->toDateTimeString(),
                'created_at' => $s->created_at?->toDateTimeString(),
            ])->all();
        }

        if ($type === 'paid') {
            return DriverSettlement::query()
                ->with('driver:id,name')
                ->where('status', DriverSettlement::STATUS_APPROVED)
                ->when($from !== '', fn ($q) => $q->whereDate('paid_at', '>=', $from))
                ->when($to !== '', fn ($q) => $q->whereDate('paid_at', '<=', $to))
                ->latest('paid_at')
                ->limit(5000)
                ->get()
                ->map(fn (DriverSettlement $s) => [
                    'reference_no' => $s->reference_no,
                    'driver_id' => $s->driver_id,
                    'driver_name' => $s->driver?->name,
                    'amount' => (float) $s->amount,
                    'method' => $s->method,
                    'paid_at' => $s->paid_at?->toDateTimeString(),
                ])->all();
        }

        $timezone = auth()->user()?->timezone ?: (string) config('app.timezone');

        return DriverCodBalance::query()
            ->with('driver:id,name,mobile')
            ->where('outstanding_amount', '>', 0)
            ->orderByDesc('outstanding_amount')
            ->limit(5000)
            ->get()
            ->map(fn (DriverCodBalance $b) => [
                'driver_id' => $b->driver_id,
                'driver_name' => $b->driver?->name,
                'mobile' => $b->driver?->mobile,
                'outstanding_amount' => (float) $b->outstanding_amount,
                'lifetime_collected' => (float) $b->lifetime_collected,
                'lifetime_remitted' => (float) $b->lifetime_remitted,
                'last_cod_at' => $this->formatReportTime($b->last_cod_at, $timezone),
                'last_settlement_at' => $this->formatReportTime($b->last_settlement_at, $timezone),
                'blocked' => $b->cod_blocked_at ? 'yes' : 'no',
            ])->all();
    }

    private function formatReportTime(mixed $time, string $timezone): ?string
    {
        if ($time === null || $time === '') {
            return null;
        }

        return get_converted_time($time, $timezone);
    }

    private function nextReference(): string
    {
        return 'COD-'.now()->format('Ymd').'-'.strtoupper(Str::random(6));
    }
}
