<?php

namespace Modules\Grocery\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Grocery\Enums\GroceryOrderChannel;
use Modules\Grocery\Models\GroceryOrder;
use Modules\Grocery\Models\GroceryStore;
use Modules\Grocery\Models\GroceryStorePayout;
use Modules\Grocery\Models\GroceryStorePayoutOrder;

/**
 * @group Grocery-Service-Store-Payout
 *
 * Builds and settles store payout batches from finalized order earnings.
 */
class StorePayoutService
{
    public function __construct(
        private readonly StoreEarningsService $earnings,
        private readonly GroceryStorePayoutMethodService $payoutMethods,
    ) {
    }

    public function minimumPayoutAmount(): float
    {
        return max((float) (get_settings('grocery_minimum_payout_amount') ?: 500), 0);
    }

    public function payoutSchedule(): string
    {
        return (string) (get_settings('grocery_store_payout_schedule') ?: 'weekly');
    }

    /**
     * @return Collection<int, GroceryOrder>
     */
    public function eligibleOrders(GroceryStore $store): Collection
    {
        return GroceryOrder::query()
            ->where('grocery_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, $this->earnings->completedStatuses()))
            ->where('channel', '!=', GroceryOrderChannel::Pos)
            ->where('is_payout', false)
            ->whereNotNull('settlement_finalized_at')
            ->where('store_net_amount', '>', 0)
            ->whereNull('grocery_store_payout_id')
            ->orderBy('created_at')
            ->get();
    }

    public function pendingBalance(GroceryStore $store): float
    {
        return (float) GroceryOrder::query()
            ->where('grocery_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, $this->earnings->completedStatuses()))
            ->where('channel', '!=', GroceryOrderChannel::Pos)
            ->where('is_payout', false)
            ->whereNotNull('settlement_finalized_at')
            ->sum('store_net_amount');
    }

    public function pendingOrderCount(GroceryStore $store): int
    {
        return (int) GroceryOrder::query()
            ->where('grocery_store_id', $store->id)
            ->whereIn('status', array_map(fn ($s) => $s->value, $this->earnings->completedStatuses()))
            ->where('channel', '!=', GroceryOrderChannel::Pos)
            ->where('is_payout', false)
            ->whereNotNull('settlement_finalized_at')
            ->count();
    }

    public function createBatch(GroceryStore $store): ?GroceryStorePayout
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
            $locked = GroceryOrder::query()
                ->whereIn('id', $lockedIds)
                ->whereNull('grocery_store_payout_id')
                ->lockForUpdate()
                ->get();

            if ($locked->count() !== count($lockedIds)) {
                return null;
            }

            $payout = GroceryStorePayout::create([
                'grocery_store_id' => $store->id,
                'amount' => $amount,
                'order_count' => $locked->count(),
                'status' => 'pending',
                'period_from' => $locked->min('created_at')?->toDateString(),
                'period_to' => $locked->max('created_at')?->toDateString(),
                'scheduled_at' => now(),
                'payout_snapshot' => $snapshot,
            ]);

            foreach ($locked as $order) {
                GroceryStorePayoutOrder::create([
                    'grocery_store_payout_id' => $payout->id,
                    'grocery_order_id' => $order->id,
                    'net_amount' => $order->store_net_amount,
                ]);

                $order->update(['grocery_store_payout_id' => $payout->id]);
            }

            return $payout->fresh(['store', 'payoutOrders.order']);
        });
    }

    public function markPaid(GroceryStorePayout $payout, ?string $referenceNo = null, ?int $processedBy = null): GroceryStorePayout
    {
        return DB::transaction(function () use ($payout, $referenceNo, $processedBy) {
            $payout->update([
                'status' => 'paid',
                'paid_at' => now(),
                'reference_no' => $referenceNo,
                'processed_by' => $processedBy,
            ]);

            GroceryOrder::query()->where('grocery_store_payout_id', $payout->id)->update(['is_payout' => true]);

            return $payout->fresh(['store', 'payoutOrders.order']);
        });
    }

    /** Cancel a non-paid payout batch and release its orders back to the unpaid pool. */
    public function cancelBatch(GroceryStorePayout $payout, ?string $notes = null): GroceryStorePayout
    {
        return DB::transaction(function () use ($payout, $notes) {
            GroceryOrder::query()->where('grocery_store_payout_id', $payout->id)->update(['grocery_store_payout_id' => null]);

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

        GroceryStore::query()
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
    public function summary(GroceryStore $store): array
    {
        $minimum = $this->minimumPayoutAmount();
        $pending = $this->pendingBalance($store);

        $paidAmount = (float) GroceryOrder::query()
            ->where('grocery_store_id', $store->id)
            ->where('channel', '!=', GroceryOrderChannel::Pos)
            ->where('is_payout', true)
            ->sum('store_net_amount');

        $paidCount = (int) GroceryOrder::query()
            ->where('grocery_store_id', $store->id)
            ->where('channel', '!=', GroceryOrderChannel::Pos)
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
    public function storeHasPayoutAccount(GroceryStore $store): bool
    {
        return $this->payoutMethods->storeHasValidPayoutAccount($store);
    }
}
