<?php

namespace Modules\Pharmacy\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Models\PharmacyCategory;
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * @group Pharmacy-Admin-Store-Catalog
 *
 * View a pharmacy branch catalog (categories and products) in the admin panel.
 */
class StoreCatalogController extends Controller
{
    /**
     * Render the store catalog overview Inertia page.
     */
    public function index(int $storeId): Response
    {
        $store = PharmacyStore::with('user')->findOrFail($storeId);

        return Inertia::render('pharmacy-delivery/admin/stores/catalog/index', [
            'store' => $store,
            'app_for' => env('APP_FOR'),
        ]);
    }

    /**
     * JSON list of catalog categories with products for a store.
     */
    public function list(int $storeId): JsonResponse
    {
        PharmacyStore::findOrFail($storeId);

        $categories = PharmacyCategory::query()
            ->where('pharmacy_store_id', $storeId)
            ->with(['products' => fn ($q) => $q->orderBy('sort_order')])
            ->withCount('products')
            ->orderBy('sort_order')
            ->get();

        return response()->json([
            'categories' => $categories,
        ]);
    }
}
