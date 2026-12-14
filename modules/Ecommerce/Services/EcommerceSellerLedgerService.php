<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ecommerce\Enums\EcommerceReturnStatus;
use Modules\Ecommerce\Models\EcommerceReturnRequest;
use Modules\Ecommerce\Models\EcommerceSellerLedgerEntry as Entry;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-SellerLedger
 *
 * The seller's money trail. A delivered share credits its `seller_net` (available after the payout hold);
 * accepted returns debit the seller; an admin can post adjustments. Entries are never edited, and a unique
 * idempotency key makes every post safe to repeat. The balance is just the sum.
 */
class EcommerceSellerLedgerService
{
    public static function holdDays(): int
    {
        return max((int) (get_settings('ecommerce_payout_hold_days') ?? 3), 0);
    }

    /** Credit a delivered share. Safe to call again. Returns null when it was already posted. */
    public function recordSale(EcommerceSubOrder $sub): ?Entry
    {
        if (! $sub->delivered_at || (float) $sub->seller_net === 0.0) {
            return null;
        }

        return $this->post(
            'sale:'.$sub->id,
            $sub->ecommerce_store_id,
            Entry::SALE,
            round((float) $sub->seller_net, 2),
            $sub->delivered_at->copy()->addDays(self::holdDays()),
            $sub->id,
            null,
            'Sale '.$sub->sub_order_no
        );
    }

    /** Debit what the seller gives back for an accepted return. */
    public function recordReturn(EcommerceReturnRequest $return): void
    {
        $subNo = EcommerceSubOrder::query()->whereKey($return->ecommerce_sub_order_id)->value('sub_order_no');

        if ((float) $return->seller_debit > 0) {
            $this->post('return:'.$return->id.':items', $return->ecommerce_store_id, Entry::RETURN_REFUND, -round((float) $return->seller_debit, 2),
                now(), $return->ecommerce_sub_order_id, $return->id, 'Return '.$return->return_no.' ('.$subNo.')');
        }
        if ((float) $return->seller_shipping_debit > 0) {
            $this->post('return:'.$return->id.':shipping', $return->ecommerce_store_id, Entry::RETURN_SHIPPING, -round((float) $return->seller_shipping_debit, 2),
                now(), $return->ecommerce_sub_order_id, $return->id, 'Shipping for return '.$return->return_no);
        }
    }

    /** Admin correction (positive or negative). The key stops a double click from posting twice. */
    public function adjust(int $storeId, float $amount, string $note, int $adminId, string $key): ?Entry
    {
        if (round($amount, 2) === 0.0) {
            return null;
        }

        return $this->post('adj:'.$storeId.':'.$key, $storeId, Entry::ADJUSTMENT, round($amount, 2), now(), null, null, $note, $adminId);
    }

    /**
     * Shares delivered that have no sale entry yet (a callback was missed). Used by the payout build and the repair
     * command so a delivered order can never silently miss its credit.
     */
    public function backfillSales(): int
    {
        $made = 0;
        EcommerceSubOrder::query()
            ->where('status', 'delivered')->whereNotNull('delivered_at')
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ecommerce_seller_ledger')->whereColumn('ecommerce_seller_ledger.ecommerce_sub_order_id', 'ecommerce_sub_orders.id')->where('type', Entry::SALE))
            ->orderBy('id')->limit(500)->get()
            ->each(function (EcommerceSubOrder $sub) use (&$made) {
                if ($this->recordSale($sub)) {
                    $made++;
                }
            });

        return $made;
    }

    /**
     * @return array{balance: float, available: float, pending: float, held: float, paid_out: float}
     *   balance = everything the platform owes the seller now (unpaid entries); available = what the next batch
     *   would pay (due credits not frozen or withheld, plus all debits); pending = credits inside the hold;
     *   held = due credits frozen by an open return or a withhold.
     */
    public function summary(int $storeId): array
    {
        $unpaid = Entry::query()->where('ecommerce_store_id', $storeId)->whereNull('payout_id')->get();
        $frozen = $this->frozenShareIds($unpaid->pluck('ecommerce_sub_order_id')->filter()->unique()->all());
        $storeWithheld = DB::table('ecommerce_stores')->where('id', $storeId)->whereNotNull('payout_withheld_at')->exists();

        $available = $pending = $held = 0.0;
        foreach ($unpaid as $e) {
            if ($e->amount < 0) {
                $available += $e->amount;
            } elseif ($e->available_at && $e->available_at->isFuture()) {
                $pending += $e->amount;
            } elseif ($storeWithheld || ($e->ecommerce_sub_order_id && isset($frozen[$e->ecommerce_sub_order_id]))) {
                $held += $e->amount;
            } else {
                $available += $e->amount;
            }
        }

        return [
            'balance' => round((float) $unpaid->sum('amount'), 2),
            'available' => round($available, 2),
            'pending' => round($pending, 2),
            'held' => round($held, 2),
            'paid_out' => round((float) Entry::query()->where('ecommerce_store_id', $storeId)->whereNotNull('payout_id')
                ->whereIn('payout_id', DB::table('ecommerce_seller_payouts')->where('status', 'paid')->select('id'))->sum('amount'), 2),
        ];
    }

    /**
     * Shares whose credits must not be paid out yet: an open return, or an admin withhold.
     *
     * @param  array<int, int>  $subOrderIds
     * @return array<int, true> keyed by sub-order id
     */
    public function frozenShareIds(array $subOrderIds): array
    {
        if ($subOrderIds === []) {
            return [];
        }
        $open = array_map(fn (EcommerceReturnStatus $s) => $s->value, array_filter(EcommerceReturnStatus::cases(), fn ($s) => $s->isOpen()));
        $ids = EcommerceReturnRequest::query()->whereIn('ecommerce_sub_order_id', $subOrderIds)->whereIn('status', $open)->pluck('ecommerce_sub_order_id')->all();
        $ids = array_merge($ids, DB::table('ecommerce_sub_orders')->whereIn('id', $subOrderIds)->whereNotNull('payout_withheld_at')->pluck('id')->all());

        return array_fill_keys($ids, true);
    }

    private function post(string $key, int $storeId, string $type, float $amount, $availableAt, ?int $subId, ?int $returnId, ?string $note, ?int $by = null): ?Entry
    {
        $entry = Entry::query()->firstOrCreate(
            ['idempotency_key' => $key],
            [
                'ecommerce_store_id' => $storeId,
                'ecommerce_sub_order_id' => $subId,
                'ecommerce_return_request_id' => $returnId,
                'type' => $type,
                'amount' => $amount,
                'available_at' => $availableAt,
                'note' => $note ? mb_substr($note, 0, 255) : null,
                'created_by' => $by,
            ]
        );

        return $entry->wasRecentlyCreated ? $entry : null;
    }

    public static function available(): bool
    {
        return Schema::hasTable('ecommerce_seller_ledger');
    }
}
