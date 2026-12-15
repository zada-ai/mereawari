<?php

namespace Modules\Grocery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Http\Controllers\UserWeb\Concerns\RendersGroceryCustomerPage;
use Modules\Grocery\Models\GroceryStoreTag;

/**
 * @group Grocery-User-Web-Stores
 *
 * Customer grocery website store listing (Inertia) with active store tags.
 */
class StoreListController extends Controller
{
    use RendersGroceryCustomerPage;

    /**
     * Render the stores listing page with store tag filters.
     */
    public function index(): Response
    {
        $tags = GroceryStoreTag::query()
            ->where('active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'image']);

        return Inertia::render('grocery/user-web/stores/index', array_merge($this->customerPageProps(), [
            'tags' => $tags,
        ]));
    }
}
