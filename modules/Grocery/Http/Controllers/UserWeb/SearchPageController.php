<?php

namespace Modules\Grocery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Http\Controllers\UserWeb\Concerns\RendersGroceryCustomerPage;

/**
 * @group Grocery-User-Web-Search
 *
 * Customer grocery website search page (Inertia).
 */
class SearchPageController extends Controller
{
    use RendersGroceryCustomerPage;

    /**
     * Render the search page with optional initial query from `q`.
     */
    public function __invoke(Request $request): Response
    {
        return Inertia::render('grocery/user-web/search/index', array_merge($this->customerPageProps(), [
            'initialQuery' => (string) $request->query('q', ''),
        ]));
    }
}
