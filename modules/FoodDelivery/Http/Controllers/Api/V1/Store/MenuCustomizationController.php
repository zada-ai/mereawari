<?php

namespace Modules\FoodDelivery\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\FoodDelivery\Http\Controllers\Api\Concerns\FormatsFoodApiResponse;
use Modules\FoodDelivery\Models\MenuItem;
use Modules\FoodDelivery\Models\MenuItemAddon;
use Modules\FoodDelivery\Models\MenuItemVariantGroup;
use Modules\FoodDelivery\Models\MenuItemVariantOption;
use Modules\FoodDelivery\Services\StorePortalContext;

/**
 * @group Food-Api-Store-Menu-Customization
 *
 * Mobile API for menu item variant groups and add-ons (portal customize sync parity).
 */
class MenuCustomizationController extends Controller
{
    use AuthorizesStorePortal;
    use FormatsFoodApiResponse;

    /**
     * MenuCustomizationController constructor.
     *
     * @param StorePortalContext $portal
     */
    public function __construct(private readonly StorePortalContext $portal)
    {
    }

    /**
     * Return variant groups and add-ons for a menu item.
     */
    public function show(int $id): JsonResponse
    {
        $this->authorizeMenu();

        $item = $this->findItem($id);

        return $this->success([
            'item' => [
                'id' => $item->id,
                'name' => $item->name,
                'base_price' => $item->base_price,
                'has_variants' => (bool) $item->has_variants,
            ],
            'variant_groups' => $item->variantGroups,
            'addons' => $item->addons,
        ]);
    }

    /**
     * Replace variant groups and add-ons for a menu item (full sync).
     */
    public function sync(Request $request, int $id): JsonResponse
    {
        $this->authorizeMenu();

        $item = MenuItem::query()
            ->where('food_store_id', $this->portal->resolveCurrentStore()->id)
            ->findOrFail($id);

        $validated = $request->validate([
            'variant_groups' => 'nullable|array',
            'variant_groups.*.name' => 'required_with:variant_groups|string|max:255',
            'variant_groups.*.is_required' => 'nullable|boolean',
            'variant_groups.*.sort_order' => 'nullable|integer|min:0',
            'variant_groups.*.options' => 'required_with:variant_groups|array|min:1',
            'variant_groups.*.options.*.name' => 'required|string|max:255',
            'variant_groups.*.options.*.price' => 'required|numeric|min:0',
            'variant_groups.*.options.*.is_default' => 'nullable|boolean',
            'variant_groups.*.options.*.active' => 'nullable|boolean',
            'variant_groups.*.options.*.sort_order' => 'nullable|integer|min:0',
            'addons' => 'nullable|array',
            'addons.*.name' => 'required_with:addons|string|max:255',
            'addons.*.price' => 'required_with:addons|numeric|min:0',
            'addons.*.food_type' => 'nullable|string|in:veg,non_veg,egg',
            'addons.*.max_quantity' => 'nullable|integer|min:1',
            'addons.*.sort_order' => 'nullable|integer|min:0',
            'addons.*.active' => 'nullable|boolean',
        ]);

        DB::transaction(function () use ($item, $validated) {
            MenuItemVariantGroup::query()
                ->where('food_menu_item_id', $item->id)
                ->delete();

            MenuItemAddon::query()
                ->where('food_menu_item_id', $item->id)
                ->delete();

            foreach ($validated['variant_groups'] ?? [] as $groupIndex => $groupData) {
                $group = MenuItemVariantGroup::create([
                    'food_menu_item_id' => $item->id,
                    'name' => $groupData['name'],
                    'is_required' => filter_var($groupData['is_required'] ?? true, FILTER_VALIDATE_BOOLEAN),
                    'sort_order' => $groupData['sort_order'] ?? $groupIndex,
                ]);

                $defaultSet = false;
                foreach ($groupData['options'] as $optionIndex => $optionData) {
                    $isDefault = filter_var($optionData['is_default'] ?? false, FILTER_VALIDATE_BOOLEAN);
                    if ($isDefault && $defaultSet) {
                        $isDefault = false;
                    }
                    if ($isDefault) {
                        $defaultSet = true;
                    }

                    MenuItemVariantOption::create([
                        'food_menu_item_variant_group_id' => $group->id,
                        'name' => $optionData['name'],
                        'price' => $optionData['price'],
                        'is_default' => $isDefault,
                        'active' => filter_var($optionData['active'] ?? true, FILTER_VALIDATE_BOOLEAN),
                        'sort_order' => $optionData['sort_order'] ?? $optionIndex,
                    ]);
                }

                if (! $defaultSet && $group->options()->exists()) {
                    $group->options()->orderBy('sort_order')->first()?->update(['is_default' => true]);
                }
            }

            foreach ($validated['addons'] ?? [] as $addonIndex => $addonData) {
                MenuItemAddon::create([
                    'food_menu_item_id' => $item->id,
                    'name' => $addonData['name'],
                    'price' => $addonData['price'],
                    'food_type' => $addonData['food_type'] ?? 'veg',
                    'max_quantity' => $addonData['max_quantity'] ?? 1,
                    'sort_order' => $addonData['sort_order'] ?? $addonIndex,
                    'active' => filter_var($addonData['active'] ?? true, FILTER_VALIDATE_BOOLEAN),
                ]);
            }

            $item->update([
                'has_variants' => ! empty($validated['variant_groups']),
            ]);
        });

        $item = $this->findItem($id);

        return $this->success([
            'item' => [
                'id' => $item->id,
                'name' => $item->name,
                'has_variants' => (bool) $item->has_variants,
            ],
            'variant_groups' => $item->variantGroups,
            'addons' => $item->addons,
            'message' => 'Variants and add-ons saved successfully.',
        ]);
    }

    private function authorizeMenu(): void
    {
        $portal = $this->authorizeStorePortal();
        $this->authorizeStoreMenu($portal);
    }

    private function findItem(int $id): MenuItem
    {
        return MenuItem::query()
            ->where('food_store_id', $this->portal->resolveCurrentStore()->id)
            ->with(['variantGroups.options', 'addons'])
            ->findOrFail($id);
    }
}
