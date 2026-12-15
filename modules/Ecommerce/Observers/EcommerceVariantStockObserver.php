<?php

namespace Modules\Ecommerce\Observers;

use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Services\EcommerceCatalogStatsService;
use Modules\Ecommerce\Services\EcommerceLowStockAlertService;

/**
 * Single hook for every path that changes stock (seller edits, quick stock editor, reservations,
 * order commits, returns): when a variant's available units cross the low-stock threshold or hit
 * zero, alert the seller after the surrounding transaction commits.
 */
class EcommerceVariantStockObserver
{
    public function updated(EcommerceProductVariant $variant): void
    {
        if (! $variant->wasChanged(['stock_qty', 'reserved_qty']) || ! $variant->is_active) {
            return;
        }

        $before = max(0, (int) $variant->getOriginal('stock_qty') - (int) $variant->getOriginal('reserved_qty'));
        $after = max(0, (int) $variant->stock_qty - (int) $variant->reserved_qty);

        $type = EcommerceLowStockAlertService::crossing($before, $after, EcommerceCatalogStatsService::lowStockThreshold());
        if ($type === null) {
            return;
        }

        $id = $variant->id;
        DB::afterCommit(function () use ($id, $type, $after) {
            $fresh = EcommerceProductVariant::query()->find($id);
            if ($fresh) {
                app(EcommerceLowStockAlertService::class)->notify($fresh, $type, $after);
            }
        });
    }
}
