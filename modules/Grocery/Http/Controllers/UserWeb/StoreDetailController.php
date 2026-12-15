<?php

namespace Modules\Grocery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Http\Controllers\UserWeb\Concerns\RendersGroceryCustomerPage;
use Modules\Grocery\Models\GroceryStore;

/**
 * @group Grocery-User-Web-Store-Detail
 *
 * Customer grocery website store detail page (Inertia).
 */
class StoreDetailController extends Controller
{
    use RendersGroceryCustomerPage;

    /**
     * Render the store detail page by store slug.
     */
    public function show(string $slug): Response
    {
        $store = GroceryStore::query()
            ->where('slug', $slug)
            ->where('approve', true)
            ->where('active', true)
            ->firstOrFail();

        return Inertia::render('grocery/user-web/stores/show', array_merge($this->customerPageProps(), [
            'storeId' => $store->id,
            'storeSlug' => $store->slug,
            'storeName' => $store->name,
        ]));
    }
}
