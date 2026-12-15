<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Exceptions\InsufficientStockException;
use Modules\Ecommerce\Models\EcommerceProductVariant;

/**
 * @group Ecommerce-Service-Inventory
 *
 * Stock accounting per variant. `stock_qty` is what the seller physically holds; `reserved_qty`
 * is the part promised to orders that have not been packed yet. Available = stock - reserved.
 *
 * Every mutation locks the variant rows (ordered by id so concurrent multi-item checkouts
 * cannot deadlock each other) and re-reads them, so two buyers can never both take the last unit.
 */
class EcommerceInventoryService
{
    /**
     * Reserve units for several variants atomically: all succeed or none do.
     *
     * @param  array<int, int>  $quantities  variantId => qty
     *
     * @throws InsufficientStockException
     */
    public function reserve(array $quantities): void
    {
        $quantities = $this->normalise($quantities);

        DB::transaction(function () use ($quantities) {
            foreach ($this->lock(array_keys($quantities), false) as $variant) {
                $qty = $quantities[$variant->id];
                $available = $variant->stock_qty - $variant->reserved_qty;

                if (! $variant->is_active || $available < $qty) {
                    throw new InsufficientStockException($variant->id, $qty, max(0, $variant->is_active ? $available : 0));
                }

                $variant->reserved_qty += $qty;
                $variant->save();
            }
        });
    }

    /**
     * Give reserved units back (order cancelled, rejected or expired).
     *
     * @param  array<int, int>  $quantities  variantId => qty
     */
    public function release(array $quantities): void
    {
        $quantities = $this->normalise($quantities);

        DB::transaction(function () use ($quantities) {
            foreach ($this->lock(array_keys($quantities)) as $variant) {
                $variant->reserved_qty = max(0, $variant->reserved_qty - $quantities[$variant->id]);
                $variant->save();
            }
        });
    }

    /**
     * The goods have left the shelf (order packed): drop both the reservation and the on-hand count.
     *
     * @param  array<int, int>  $quantities  variantId => qty
     */
    public function commit(array $quantities): void
    {
        $quantities = $this->normalise($quantities);

        DB::transaction(function () use ($quantities) {
            foreach ($this->lock(array_keys($quantities)) as $variant) {
                $qty = $quantities[$variant->id];
                $variant->reserved_qty = max(0, $variant->reserved_qty - $qty);
                $variant->stock_qty = max(0, $variant->stock_qty - $qty);
                $variant->save();
            }
        });
    }

    /**
     * A returned item is back on the shelf.
     *
     * @param  array<int, int>  $quantities  variantId => qty
     */
    public function restock(array $quantities): void
    {
        $quantities = $this->normalise($quantities);

        DB::transaction(function () use ($quantities) {
            foreach ($this->lock(array_keys($quantities)) as $variant) {
                $variant->stock_qty += $quantities[$variant->id];
                $variant->save();
            }
        });
    }

    /**
     * Seller declares the on-hand count. It can never go below what is already promised to orders.
     *
     * @throws InsufficientStockException
     */
    public function setStock(int $variantId, int $stockQty): EcommerceProductVariant
    {
        return DB::transaction(function () use ($variantId, $stockQty) {
            $variant = EcommerceProductVariant::query()->lockForUpdate()->findOrFail($variantId);

            if ($stockQty < $variant->reserved_qty) {
                throw new InsufficientStockException($variant->id, $variant->reserved_qty, $stockQty);
            }

            $variant->stock_qty = max(0, $stockQty);
            $variant->save();

            return $variant;
        });
    }

    /**
     * @param  array<int, int>  $quantities
     * @return array<int, int> positive integer quantities keyed by variant id, duplicates summed
     */
    private function normalise(array $quantities): array
    {
        $out = [];
        foreach ($quantities as $variantId => $qty) {
            $qty = (int) $qty;
            if ($qty > 0) {
                $out[(int) $variantId] = ($out[(int) $variantId] ?? 0) + $qty;
            }
        }
        ksort($out);

        return $out;
    }

    /**
     * Lock the variant rows in id order. A missing/deleted variant is a hard error for reservations.
     *
     * Releasing/committing must still work for a variant the seller deleted after the order was
     * placed, so only reservations refuse soft-deleted rows.
     *
     * @param  array<int, int>  $ids
     * @return \Illuminate\Support\Collection<int, EcommerceProductVariant>
     */
    private function lock(array $ids, bool $allowTrashed = true)
    {
        $variants = EcommerceProductVariant::query()
            ->when($allowTrashed, fn ($q) => $q->withTrashed())
            ->whereIn('id', $ids)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        if ($variants->count() !== count($ids)) {
            $missing = array_values(array_diff($ids, $variants->pluck('id')->all()));
            throw new InsufficientStockException((int) $missing[0], 1, 0);
        }

        return $variants;
    }
}
