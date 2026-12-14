<?php

namespace Modules\FoodDelivery\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\FoodDelivery\Enums\FoodOrderChannel;
use Modules\FoodDelivery\Models\FoodOrder;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\FoodStorePayout;
use Modules\FoodDelivery\Models\FoodStorePayoutOrder;

/**
 * @group Food-Service-Store-Payout
 *
 * Builds and settles store payout batches from finalized order earnings.
 */
class StorePayoutService
{
    /**
     * StorePayoutService constructor.
     *
     * @param  StoreEarningsService  $earnings
     * @param  StorePayoutMethodService  $payoutMethods
     */
    public function __construct(
        private readonly StoreEarningsService $earnings,
        private readonly StorePayoutMethodService $payoutMethods,
    ) {
    }

    /**
     * Configured minimum payout amount (never negative).
     */
    public function minimumPayoutAmount(): float
    {
        return max((float) (get_settings('food_minimum_payout_amount') ?: 500), 0);
    }

    /**
     * Configured payout schedule (e.g. weekly or manual).
     */
    public function payoutSchedule(): string
    {
        return (string) (get_settings('food_store_payout_schedule') ?: 'weekly');
    }

    /**
     * Settled, unpaid orders eligible to include in a payout batch.
     *
     * @return Collection<int, FoodOrder>
     */
    public function eligibleOrders(FoodStore $store): Collection
    {
        return FoodOrder::query()
            ->where('food_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, $this->earnings->completedStatuses()))
            ->where('order_channel', '!=', FoodOrderChannel::Pos)
            ->where('is_payout', false)
            ->whereNotNull('settlement_finalized_at')
            ->where('store_net_amount', '>', 0)
            ->whereNull('food_store_payout_id')
            ->orderBy('created_at')
            ->get();
    }

    /**
     * Sum of store net amounts still awaiting payout.
     */
    public function pendingBalance(FoodStore $store): float
    {
        return (float) FoodOrder::query()
            ->where('food_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, $this->earnings->completedStatuses()))
            ->where('order_channel', '!=', FoodOrderChannel::Pos)
            ->where('is_payout', false)
            ->whereNotNull('settlement_finalized_at')
            ->sum('store_net_amount');
    }

    /**
     * Count of settled orders still awaiting payout.
     */
    public function pendingOrderCount(FoodStore $store): int
    {
        return (int) FoodOrder::query()
            ->where('food_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, $this->earnings->completedStatuses()))
            ->where('order_channel', '!=', FoodOrderChannel::Pos)
            ->where('is_payout', false)
            ->whereNotNull('settlement_finalized_at')
            ->count();
    }

    /**
     * Create a pending payout batch when balance meets the minimum and account is valid.
     */
    public function createBatch(FoodStore $store, ?string $notes = null): ?FoodStorePayout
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

        return DB::transaction(function () use ($store, $orders, $amount, $notes, $snapshot) {
            $lockedIds = $orders->pluck('id')->all();
            $locked = FoodOrder::query()
                ->whereIn('id', $lockedIds)
                ->whereNull('food_store_payout_id')
                ->lockForUpdate()
                ->get();

            if ($locked->count() !== count($lockedIds)) {
                return null;
            }

            $payout = FoodStorePayout::create([
                'food_store_id' => $store->id,
                'amount' => $amount,
                'order_count' => $locked->count(),
                'status' => 'pending',
                'period_from' => $locked->min('created_at')?->toDateString(),
                'period_to' => $locked->max('created_at')?->toDateString(),
                'scheduled_at' => now(),
                'notes' => $notes,
                'payout_snapshot' => $snapshot,
            ]);

            foreach ($locked as $order) {
                FoodStorePayoutOrder::create([
                    'food_store_payout_id' => $payout->id,
                    'food_order_id' => $order->id,
                    'net_amount' => $order->store_net_amount,
                ]);

                $order->update(['food_store_payout_id' => $payout->id]);
            }

            return $payout->fresh(['store', 'payoutOrders.order']);
        });
    }

    /**
     * Mark a payout batch as paid and flag its orders as paid out.
     */
    public function markPaid(FoodStorePayout $payout, ?string $referenceNo = null, ?int $processedBy = null, ?string $notes = null): FoodStorePayout
    {
        return DB::transaction(function () use ($payout, $referenceNo, $processedBy, $notes) {
            $payout->update([
                'status' => 'paid',
                'paid_at' => now(),
                'reference_no' => $referenceNo,
                'processed_by' => $processedBy,
                'notes' => $notes ? trim(($payout->notes ? $payout->notes."\n" : '').$notes) : $payout->notes,
            ]);

            FoodOrder::query()
                ->where('food_store_payout_id', $payout->id)
                ->update(['is_payout' => true]);

            return $payout->fresh(['store', 'payoutOrders.order']);
        });
    }

    /**
     * Cancel a payout batch and release its orders back to pending.
     */
    public function cancelBatch(FoodStorePayout $payout, ?string $notes = null): FoodStorePayout
    {
        return DB::transaction(function () use ($payout, $notes) {
            FoodOrder::query()
                ->where('food_store_payout_id', $payout->id)
                ->update(['food_store_payout_id' => null]);

            $payout->update([
                'status' => 'cancelled',
                'notes' => $notes ? trim(($payout->notes ? $payout->notes."\n" : '').$notes) : $payout->notes,
            ]);

            return $payout->fresh(['store']);
        });
    }

    /**
     * Auto-create payout batches for all active stores when schedule is not manual.
     *
     * @return array{created: int, skipped: int}
     */
    public function processScheduledBatches(): array
    {
        if ($this->payoutSchedule() === 'manual') {
            return ['created' => 0, 'skipped' => 0];
        }

        $created = 0;
        $skipped = 0;

        FoodStore::query()
            ->where('active', true)
            ->where('approve', true)
            ->orderBy('id')
            ->chunkById(50, function ($stores) use (&$created, &$skipped) {
                foreach ($stores as $store) {
                    $batch = $this->createBatch($store, 'Auto-generated payout batch');

                    if ($batch) {
                        $created++;
                    } else {
                        $skipped++;
                    }
                }
            });

        return ['created' => $created, 'skipped' => $skipped];
    }

    /**
     * Payout summary for store portal / admin (pending, paid, minimum, schedule).
     *
     * @return array<string, mixed>
     */
    public function summary(FoodStore $store): array
    {
        $minimum = $this->minimumPayoutAmount();
        $pending = $this->pendingBalance($store);
        $pendingCount = $this->pendingOrderCount($store);

        $paidAmount = (float) FoodOrder::query()
            ->where('food_store_id', $store->id)
            ->where('order_channel', '!=', FoodOrderChannel::Pos)
            ->where('is_payout', true)
            ->sum('store_net_amount');

        $paidCount = (int) FoodOrder::query()
            ->where('food_store_id', $store->id)
            ->where('order_channel', '!=', FoodOrderChannel::Pos)
            ->where('is_payout', true)
            ->count();

        return [
            'pending_amount' => $pending,
            'pending_count' => $pendingCount,
            'paid_amount' => $paidAmount,
            'paid_count' => $paidCount,
            'total_earnings' => $pending + $paidAmount,
            'minimum_payout_amount' => $minimum,
            'amount_until_minimum' => max(0, round($minimum - $pending, 2)),
            'payout_schedule' => $this->payoutSchedule(),
            'has_payout_account' => $this->storeHasPayoutAccount($store),
        ];
    }

    /**
     * Whether the store has a valid payout method with required fields filled.
     */
    public function storeHasPayoutAccount(FoodStore $store): bool
    {
        return $this->payoutMethods->storeHasValidPayoutAccount($store);
    }
}
