<?php

namespace Modules\Pharmacy\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\Store\Concerns\ResolvesStorePortal;
use Modules\Pharmacy\Models\PharmacyCategory;

/**
 * @group Pharmacy-Store-Catalog
 *
 * Store portal catalog overview: category/product tree for the active branch.
 */
class CatalogController extends Controller
{
    use ResolvesStorePortal;

    /**
     * Render the store catalog management index page.
     */
    public function index(): Response
    {
        if (! $this->portal()->canManageInventory()) {
            abort(403, 'Catalog management is not available for your role.');
        }

        $store = $this->ownedStore();

        return Inertia::render('pharmacy-delivery/store/catalog/index', array_merge($this->portalPageProps(), [
            'store' => $store,
        ]));
    }

    /**
     * Return catalog categories with products for the active branch.
     */
    public function list(): JsonResponse
    {
        if ($response = $this->requireInventoryAccess()) {
            return $response;
        }

        $store = $this->ownedStore();

        $categories = PharmacyCategory::query()
            ->where('pharmacy_store_id', $store->id)
            ->with(['products' => fn ($q) => $q->orderBy('sort_order')])
            ->withCount('products')
            ->orderBy('sort_order')
            ->get();

        return response()->json(['categories' => $categories]);
    }
}
