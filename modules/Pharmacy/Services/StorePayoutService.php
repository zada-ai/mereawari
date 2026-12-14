<?php

namespace Modules\Pharmacy\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Pharmacy\Enums\PharmacyOrderChannel;
use Modules\Pharmacy\Models\PharmacyOrder;
use Modules\Pharmacy\Models\PharmacyStore;
use Modules\Pharmacy\Models\PharmacyStorePayout;
use Modules\Pharmacy\Models\PharmacyStorePayoutOrder;

/**
 * @group Pharmacy-Service-Store-Payout
 *
 * Builds and settles store payout batches from finalized order earnings.
 */
class StorePayoutService
{
    public function __construct(
        private readonly StoreEarningsService $earnings,
        private readonly PharmacyStorePayoutMethodService $payoutMethods,
    ) {
    }

    public function minimumPayoutAmount(): float
    {
        return max((float) (get_settings('pharmacy_minimum_payout_amount') ?: 500), 0);
    }

    public function payoutSchedule(): string
    {
        return (string) (get_settings('pharmacy_store_payout_schedule') ?: 'weekly');
    }

    /**
     * @return Collection<int, PharmacyOrder>
     */
    public function eligibleOrders(PharmacyStore $store): Collection
    {
        return PharmacyOrder::query()
            ->where('pharmacy_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, $this->earnings->completedStatuses()))
            ->where('channel', '!=', PharmacyOrderChannel::Pos)
            ->where('is_payout', false)
            ->whereNotNull('settlement_finalized_at')
            ->where('store_net_amount', '>', 0)
            ->whereNull('pharmacy_store_payout_id')
            ->orderBy('created_at')
            ->get();
    }

    public function pendingBalance(PharmacyStore $store): float
    {
        return (float) PharmacyOrder::query()
            ->where('pharmacy_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, $this->earnings->completedStatuses()))
            ->where('channel', '!=', PharmacyOrderChannel::Pos)
            ->where('is_payout', false)
            ->whereNotNull('settlement_finalized_at')
            ->sum('store_net_amount');
    }

    public function pendingOrderCount(PharmacyStore $store): int
    {
        return (int) PharmacyOrder::query()
            ->where('pharmacy_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, $this->earnings->completedStatuses()))
            ->where('channel', '!=', PharmacyOrderChannel::Pos)
            ->where('is_payout', false)
            ->whereNotNull('settlement_finalized_at')
            ->count();
    }

    public function createBatch(PharmacyStore $store): ?PharmacyStorePayout
    {
        if (! $this->storeHasPayoutAccount($store)) {
            return null;
        }

        $orders = $this->eligibleOrders($store);

        if ($orders->isEmpty()) {
            return null;
        }

        $amount = round((float) $orders->sum('store_net_amount'), 2);

        if ($amount < $this->minimumPayoutAmount()) {
            return null;
        }

        $snapshot = $this->payoutMethods->buildSnapshot($store);

        return DB::transaction(function () use ($store, $orders, $amount, $snapshot) {
            $lockedIds = $orders->pluck('id')->all();
            $locked = PharmacyOrder::query()
                ->whereIn('id', $lockedIds)
                ->whereNull('pharmacy_store_payout_id')
                ->lockForUpdate()
                ->get();

            if ($locked->count() !== count($lockedIds)) {
                return null;
            }

            $payout = PharmacyStorePayout::create([
                'pharmacy_store_id' => $store->id,
                'amount' => $amount,
                'order_count' => $locked->count(),
                'status' => 'pending',
                'period_from' => $locked->min('created_at')?->toDateString(),
                'period_to' => $locked->max('created_at')?->toDateString(),
                'scheduled_at' => now(),
                'payout_snapshot' => $snapshot,
            ]);

            foreach ($locked as $order) {
                PharmacyStorePayoutOrder::create([
                    'pharmacy_store_payout_id' => $payout->id,
                    'pharmacy_order_id' => $order->id,
                    'net_amount' => $order->store_net_amount,
                ]);

                $order->update(['pharmacy_store_payout_id' => $payout->id]);
            }

            return $payout->fresh(['store', 'payoutOrders.order']);
        });
    }

    public function markPaid(PharmacyStorePayout $payout, ?string $referenceNo = null, ?int $processedBy = null): PharmacyStorePayout
    {
        return DB::transaction(function () use ($payout, $referenceNo, $processedBy) {
            $payout->update([
                'status' => 'paid',
                'paid_at' => now(),
                'reference_no' => $referenceNo,
                'processed_by' => $processedBy,
            ]);

            PharmacyOrder::query()->where('pharmacy_store_payout_id', $payout->id)->update(['is_payout' => true]);

            return $payout->fresh(['store', 'payoutOrders.order']);
        });
    }

    /** Cancel a non-paid payout batch and release its orders back to the unpaid pool. */
    public function cancelBatch(PharmacyStorePayout $payout, ?string $notes = null): PharmacyStorePayout
    {
        return DB::transaction(function () use ($payout, $notes) {
            PharmacyOrder::query()->where('pharmacy_store_payout_id', $payout->id)->update(['pharmacy_store_payout_id' => null]);

            $payout->update([
                'status' => 'cancelled',
                'notes' => $notes ? trim(($payout->notes ? $payout->notes."\n" : '').$notes) : $payout->notes,
            ]);

            return $payout->fresh(['store']);
        });
    }

    /**
     * @return array{created: int, skipped: int}
     */
    public function processScheduledBatches(): array
    {
        if ($this->payoutSchedule() === 'manual') {
            return ['created' => 0, 'skipped' => 0];
        }

        $created = 0;
        $skipped = 0;

        PharmacyStore::query()
            ->where('active', true)
            ->where('approve', true)
            ->orderBy('id')
            ->chunkById(50, function ($stores) use (&$created, &$skipped) {
                foreach ($stores as $store) {
                    $this->createBatch($store) ? $created++ : $skipped++;
                }
            });

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * @return array<string, mixed>
     */
    public function summary(PharmacyStore $store): array
    {
        $minimum = $this->minimumPayoutAmount();
        $pending = $this->pendingBalance($store);

        $paidAmount = (float) PharmacyOrder::query()
            ->where('pharmacy_store_id', $store->id)
            ->where('channel', '!=', PharmacyOrderChannel::Pos)
            ->where('is_payout', true)
            ->sum('store_net_amount');

        $paidCount = (int) PharmacyOrder::query()
            ->where('pharmacy_store_id', $store->id)
            ->where('channel', '!=', PharmacyOrderChannel::Pos)
            ->where('is_payout', true)
            ->count();

        return [
            'pending_amount' => $pending,
            'pending_count' => $this->pendingOrderCount($store),
            'paid_amount' => $paidAmount,
            'paid_count' => $paidCount,
            'total_earnings' => $pending + $paidAmount,
            'minimum_payout_amount' => $minimum,
            'amount_until_minimum' => max(0, round($minimum - $pending, 2)),
            'payout_schedule' => $this->payoutSchedule(),
            'has_payout_account' => $this->storeHasPayoutAccount($store),
        ];
    }

    /** Whether the store has a valid payout method with required fields filled. */
    public function storeHasPayoutAccount(PharmacyStore $store): bool
    {
        return $this->payoutMethods->storeHasValidPayoutAccount($store);
    }
}
