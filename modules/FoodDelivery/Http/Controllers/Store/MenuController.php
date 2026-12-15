<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\FoodDelivery\Models\MenuCategory;

/**
 * @group Food-Store-Menu
 *
 * Store portal menu overview and category/item tree for the active branch.
 */
class MenuController extends Controller
{
    use ResolvesStorePortal;

    /**
     * Render the store menu management index page.
     */
    public function index(): Response
    {
        if (! $this->portal()->canManageMenu()) {
            abort(403, 'Menu management is not available for your role.');
        }

        $store = $this->ownedStore();

        return Inertia::render('food-delivery/store/menu/index', array_merge($this->portalPageProps(), [
            'store' => $store,
        ]));
    }

    /**
     * Return menu categories with items for the active branch.
     */
    public function list(): JsonResponse
    {
        if ($response = $this->requireMenuAccess()) {
            return $response;
        }

        $store = $this->ownedStore();

        $categories = MenuCategory::query()
            ->where('food_store_id', $store->id)
            ->with(['items' => fn ($q) => $q->withCount(['variantGroups', 'addons'])->orderBy('sort_order')])
            ->withCount('items')
            ->orderBy('sort_order')
            ->get();

        return response()->json(['categories' => $categories]);
    }
}
