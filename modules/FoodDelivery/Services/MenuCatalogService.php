<?php

namespace Modules\FoodDelivery\Services;

use Illuminate\Database\Eloquent\Collection;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuCategory;

/**
 * @group Food-Service-Menu-Catalog
 *
 * Visible store menu categories/items and offers for API / user-web.
 */
class MenuCatalogService
{
    /**
     * MenuCatalogService constructor.
     *
     * @param StoreDiscoveryService $storeDiscovery
     */
    public function __construct(
        private readonly StoreDiscoveryService $storeDiscovery
    ) {}

    /**
     * Menu categories with available items for a store in delivery range.
     *
     * @param  array{lat: float, lng: float}  $location
     */
    public function getStoreMenu(int $storeId, array $location): ?array
    {
        $store = $this->storeDiscovery->findVisible($storeId, $location);

        if (! $store) {
            return null;
        }

        $categories = MenuCategory::query()
            ->where('food_store_id', $store->id)
            ->where('active', true)
            ->with(['items' => function ($query) {
                $query->where('active', true)
                    ->where('is_available', true)
                    ->orderBy('sort_order')
                    ->with([
                        'variantGroups.options' => fn ($options) => $options->where('active', true)->orderBy('sort_order'),
                        'addons' => fn ($addons) => $addons->where('active', true)->orderBy('sort_order'),
                    ]);
            }])
            ->orderBy('sort_order')
            ->get()
            ->filter(fn (MenuCategory $category) => $category->items->isNotEmpty())
            ->values();

        $store->loadMissing(['activeOffers.promoCode:id,code']);

        return [
            'store' => $store,
            'categories' => $categories,
            'offers' => $store->activeOffers,
        ];
    }

    /**
     * Active offers for a store visible at the customer's location.
     *
     * @param  array{lat: float, lng: float}  $location
     */
    public function getStoreOffers(int $storeId, array $location): ?Collection
    {
        $store = $this->storeDiscovery->findVisible($storeId, $location);

        if (! $store) {
            return null;
        }

        return $store->activeOffers()->with('promoCode:id,code')->get();
    }
}
