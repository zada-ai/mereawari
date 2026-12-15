<?php

namespace Modules\Grocery\Services;

use Modules\Grocery\Models\GroceryCategory;

/**
 * @group Grocery-Service-Catalog
 *
 * Visible store categories/products for the customer API.
 */
class GroceryCatalogService
{
    public function __construct(
        private readonly StoreDiscoveryService $storeDiscovery,
    ) {
    }

    /**
     * Category tree with available products for a store in delivery range.
     *
     * @param  array{lat: float, lng: float}  $location
     */
    public function getStoreCatalog(int $storeId, array $location): ?array
    {
        $store = $this->storeDiscovery->findVisible($storeId, $location);

        if (! $store) {
            return null;
        }

        $categories = GroceryCategory::query()
            ->where('grocery_store_id', $store->id)
            ->where('active', true)
            ->with(['products' => function ($query) {
                $query->where('active', true)
                    ->where('is_available', true)
                    ->orderBy('sort_order')
                    ->with(['productAttributes']);
            }])
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (GroceryCategory $category) => $category->products->isNotEmpty())
            ->values();

        $store->loadMissing(['activeOffers.promoCode:id,code']);

        return [
            'store' => $store,
            'categories' => $categories,
            'offers' => $store->activeOffers,
        ];
    }
}
