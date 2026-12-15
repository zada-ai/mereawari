<?php

namespace Modules\FoodDelivery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\FoodDelivery\Models\FoodStore;
use Modules\FoodDelivery\Models\MenuCategory;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @group Food-Admin-Store-Menu
 *
 * View a restaurant branch menu (categories and items) in the admin panel.
 */
class StoreMenuController extends Controller
{
    /**
     * Render the store menu overview Inertia page.
     */
    public function index(int $storeId): Response
    {
        $store = FoodStore::with('user')->findOrFail($storeId);

        return Inertia::render('food-delivery/admin/stores/menu/index', [
            'store' => $store,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * JSON list of menu categories with items for a store.
     */
    public function list(int $storeId): JsonResponse
    {
        FoodStore::findOrFail($storeId);

        $categories = MenuCategory::query()
            ->where('food_store_id', $storeId)
            ->with(['items' => fn ($q) => $q->withCount(['variantGroups', 'addons'])->orderBy('sort_order')])
            ->withCount('items')
            ->orderBy('sort_order')
            ->get();

        return response()->json([
            'categories' => $categories,
        ]);
    }
}
