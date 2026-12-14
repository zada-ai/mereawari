<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Ecommerce\Exceptions\EcommerceOrderException;
use Modules\Ecommerce\Models\EcommerceSellerLedgerEntry as Entry;
use Modules\Ecommerce\Models\EcommerceSellerPayout as Payout;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceSubOrder;

/**
 * @group Ecommerce-Service-Payout
 *
 * Turns what the platform owes a seller into payout batches. A batch sweeps every payable ledger entry of one seller:
 *   - sale credits whose hold has ended and whose share has no open return and no withhold (and the seller is not
 *     withheld),
 *   - every debit (return refunds and shipping come off the seller whenever they are known, even from credits that
 *     are still in their hold),
 *   - adjustments that are due.
 * Debits larger than the credits carry over to the next batch. The platform moves no real money here: an admin pays
 * the seller outside the system and records it with a reference (mark paid), or cancels the batch to release it.
 * Each entry belongs to at most one batch (`payout_id` set under a row lock), so two builds can never pay it twice.
 */
class EcommercePayoutService
{
    public function __construct(
        private readonly EcommerceSellerLedgerService $ledger,
        private readonly EcommerceStorePayoutMethodService $methods,
    ) {
    }

    public static function minimumAmount(): float
    {
        return max((float) (get_settings('ecommerce_minimum_payout_amount') ?? 500), 0);
    }

    /**
     * Build a batch for one seller, or null when nothing is payable, the total is below the minimum, the seller is
     * withheld, or they have no payout account on file.
     */
    public function build(int $storeId): ?Payout
    {
        $this->ledger->backfillSales();

        return DB::transaction(function () use ($storeId) {
            $store = EcommerceStore::query()->whereKey($storeId)->lockForUpdate()->first();
            if (! $store || $store->payout_withheld_at || ! $this->methods->storeHasValidPayoutAccount($store)) {
                return null;
            }

            $unpaid = Entry::query()->where('ecommerce_store_id', $storeId)->whereNull('payout_id')->orderBy('id')->lockForUpdate()->get();
            if ($unpaid->isEmpty()) {
                return null;
            }
            $frozen = $this->ledger->frozenShareIds($unpaid->pluck('ecommerce_sub_order_id')->filter()->unique()->all());

            $take = $unpaid->filter(fn (Entry $e) => $e->amount < 0
                || (($e->available_at === null || $e->available_at->lessThanOrEqualTo(now())) && ! ($e->ecommerce_sub_order_id && isset($frozen[$e->ecommerce_sub_order_id]))));
            $total = round((float) $take->sum('amount'), 2);
            if ($take->isEmpty() || $total <= 0 || $total < self::minimumAmount()) {
                return null;
            }

            $payout = Payout::query()->create([
                'payout_no' => 'PO'.now()->format('ymd').strtoupper(Str::random(6)),
                'ecommerce_store_id' => $storeId,
                'amount' => $total,
                'entry_count' => $take->count(),
                'status' => Payout::PENDING,
                'payout_snapshot' => $this->methods->buildSnapshot($store),
            ]);
            Entry::query()->whereIn('id', $take->pluck('id'))->whereNull('payout_id')->update(['payout_id' => $payout->id]);

            return $payout;
        });
    }

    /** Build batches for every seller that has anything unpaid. Returns how many were made. */
    public function buildAll(): int
    {
        $this->ledger->backfillSales();   // a delivered share whose callback was missed still counts
        $made = 0;
        Entry::query()->whereNull('payout_id')->distinct()->orderBy('ecommerce_store_id')->pluck('ecommerce_store_id')
            ->each(function ($storeId) use (&$made) {
                if ($this->build((int) $storeId)) {
                    $made++;
                }
            });

        return $made;
    }

    public function markPaid(int $payoutId, string $reference, int $adminId, ?string $notes = null): Payout
    {
        if (trim($reference) === '') {
            throw new EcommerceOrderException('reference_required', 'Enter the payment reference.', 422);
        }

        return DB::transaction(function () use ($payoutId, $reference, $adminId, $notes) {
            $payout = Payout::query()->whereKey($payoutId)->lockForUpdate()->first();
            if (! $payout) {
                throw new EcommerceOrderException('not_found', 'Payout not found.', 404);
            }
            if ($payout->status !== Payout::PENDING) {
                throw new EcommerceOrderException('invalid_state', 'Only a pending payout can be marked paid.', 409);
            }
            $payout->update(['status' => Payout::PAID, 'reference_no' => mb_substr($reference, 0, 191), 'notes' => $notes, 'processed_by' => $adminId, 'paid_at' => now()]);

            return $payout->fresh();
        });
    }

    /** Release a batch that will not be paid: its entries become payable again. */
    public function cancel(int $payoutId, int $adminId, ?string $notes = null): Payout
    {
        return DB::transaction(function () use ($payoutId, $adminId, $notes) {
            $payout = Payout::query()->whereKey($payoutId)->lockForUpdate()->first();
            if (! $payout) {
                throw new EcommerceOrderException('not_found', 'Payout not found.', 404);
            }
            if ($payout->status !== Payout::PENDING) {
                throw new EcommerceOrderException('invalid_state', 'Only a pending payout can be cancelled.', 409);
            }
            Entry::query()->where('payout_id', $payout->id)->update(['payout_id' => null]);
            $payout->update(['status' => Payout::CANCELLED, 'notes' => $notes, 'processed_by' => $adminId]);

            return $payout->fresh();
        });
    }

    /** Hold back one share's credit (null $subOrderId = the whole seller) until an admin resumes it. */
    public function withhold(int $storeId, ?int $subOrderId, string $reason): void
    {
        $values = ['payout_withheld_at' => now(), 'payout_withheld_reason' => mb_substr($reason, 0, 255)];
        if ($subOrderId) {
            EcommerceSubOrder::query()->whereKey($subOrderId)->where('ecommerce_store_id', $storeId)->update($values);
        } else {
            EcommerceStore::query()->whereKey($storeId)->update($values);
        }
    }

    public function resume(int $storeId, ?int $subOrderId): void
    {
        $values = ['payout_withheld_at' => null, 'payout_withheld_reason' => null];
        if ($subOrderId) {
            EcommerceSubOrder::query()->whereKey($subOrderId)->where('ecommerce_store_id', $storeId)->update($values);
        } else {
            EcommerceStore::query()->whereKey($storeId)->update($values);
        }
    }
}
