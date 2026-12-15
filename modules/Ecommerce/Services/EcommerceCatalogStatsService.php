<?php

namespace Modules\Ecommerce\Services;

use Illuminate\Support\Facades\DB;
use Modules\Ecommerce\Models\EcommerceBrand;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommerceProduct;
use Modules\Ecommerce\Models\EcommerceProductVariant;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Models\EcommerceStoreOwner;

/**
 * @group Ecommerce-Service-CatalogStats
 *
 * Catalog/seller headline numbers for the dashboards. Order and revenue figures join in once
 * orders exist.
 */
class EcommerceCatalogStatsService
{
    /** Units at or below which a variant counts as low on stock (platform setting, default 5). */
    public static function lowStockThreshold(): int
    {
        $value = get_settings('ecommerce_low_stock_threshold');

        return $value === null || $value === '' ? 5 : max(0, (int) $value);
    }

    /** @return array<string, int> */
    public function forStore(EcommerceStore $store): array
    {
        $products = EcommerceProduct::query()->where('ecommerce_store_id', $store->id);
        $variants = EcommerceProductVariant::query()->where('ecommerce_store_id', $store->id)->where('is_active', true);

        return [
            'products_total' => (clone $products)->count(),
            'products_active' => (clone $products)->where('status', EcommerceProduct::STATUS_ACTIVE)->count(),
            'products_draft' => (clone $products)->where('status', EcommerceProduct::STATUS_DRAFT)->count(),
            'products_hidden' => (clone $products)->where('status', EcommerceProduct::STATUS_HIDDEN)->count(),
            'variants_total' => (clone $variants)->count(),
            'out_of_stock' => (clone $variants)->whereRaw('stock_qty - reserved_qty <= 0')->count(),
            'low_stock' => (clone $variants)->whereRaw('stock_qty - reserved_qty > 0 AND stock_qty - reserved_qty <= ?', [self::lowStockThreshold()])->count(),
            'units_reserved' => (int) (clone $variants)->sum('reserved_qty'),
        ];
    }

    /** @return array<string, int> */
    public function marketplace(): array
    {
        return [
            'sellers_pending' => EcommerceStoreOwner::query()->where('approve', false)->count(),
            'sellers_approved' => EcommerceStoreOwner::query()->where('approve', true)->count(),
            'branches_pending' => EcommerceStore::query()->where('approve', false)->count(),
            'branches_live' => EcommerceStore::query()->where('approve', true)->where('active', true)->count(),
            'products_total' => EcommerceProduct::query()->count(),
            'products_active' => EcommerceProduct::query()->where('status', EcommerceProduct::STATUS_ACTIVE)->count(),
            'products_hidden' => EcommerceProduct::query()->where('status', EcommerceProduct::STATUS_HIDDEN)->count(),
            'variants_total' => EcommerceProductVariant::query()->count(),
            'out_of_stock' => EcommerceProductVariant::query()->where('is_active', true)->whereRaw('stock_qty - reserved_qty <= 0')->count(),
            'categories' => EcommerceCategory::query()->count(),
            'brands' => EcommerceBrand::query()->count(),
        ];
    }

    /**
     * Top categories by product count, for the admin dashboard.
     *
     * @return list<array{name: string, products: int}>
     */
    public function topCategories(int $limit = 5): array
    {
        return EcommerceCategory::query()
            ->select('ecommerce_categories.name', DB::raw('COUNT(ecommerce_products.id) as products'))
            ->join('ecommerce_products', function ($join) {
                $join->on('ecommerce_products.ecommerce_category_id', '=', 'ecommerce_categories.id')
                    ->whereNull('ecommerce_products.deleted_at');
            })
            ->groupBy('ecommerce_categories.id', 'ecommerce_categories.name')
            ->orderByDesc('products')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => ['name' => $r->name, 'products' => (int) $r->products])
            ->all();
    }
}
