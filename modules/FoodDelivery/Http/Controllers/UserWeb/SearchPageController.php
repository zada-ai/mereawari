<?php

namespace Modules\FoodDelivery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\UserWeb\Concerns\RendersFoodCustomerPage;

/**
 * @group Food-User-Web-Search
 *
 * Customer food website search page (Inertia).
 */
class SearchPageController extends Controller
{
    use RendersFoodCustomerPage;

    /**
     * Render the search page with optional initial query from `q`.
     */
    public function __invoke(Request $request): Response
    {
        return Inertia::render('food-delivery/user-web/search/index', array_merge($this->customerPageProps(), [
            'initialQuery' => (string) $request->query('q', ''),
        ]));
    }
}
