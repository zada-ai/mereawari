<?php

namespace Modules\Grocery\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Models\GroceryCategory;
use Modules\Grocery\Models\GroceryStore;

/**
 * @group Grocery-Admin-Store-Catalog
 *
 * View a grocery branch catalog (categories and products) in the admin panel.
 */
class StoreCatalogController extends Controller
{
    /**
     * Render the store catalog overview Inertia page.
     */
    public function index(int $storeId): Response
    {
        $store = GroceryStore::with('user')->findOrFail($storeId);

        return Inertia::render('grocery-delivery/admin/stores/catalog/index', [
            'store' => $store,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * JSON list of catalog categories with products for a store.
     */
    public function list(int $storeId): JsonResponse
    {
        GroceryStore::findOrFail($storeId);

        $categories = GroceryCategory::query()
            ->where('grocery_store_id', $storeId)
            ->with(['products' => fn ($q) => $q->orderBy('sort_order')])
            ->withCount('products')
            ->orderBy('sort_order')
            ->get();

        return response()->json([
            'categories' => $categories,
        ]);
    }
}
