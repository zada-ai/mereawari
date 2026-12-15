<?php

namespace Modules\Pharmacy\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\UserWeb\Concerns\RendersPharmacyCustomerPage;

/**
 * @group Pharmacy-User-Web-Search
 *
 * Customer pharmacy website search page (Inertia).
 */
class SearchPageController extends Controller
{
    use RendersPharmacyCustomerPage;

    /**
     * Render the search page with optional initial query from `q`.
     */
    public function __invoke(Request $request): Response
    {
        return Inertia::render('pharmacy/user-web/search/index', array_merge($this->customerPageProps(), [
            'initialQuery' => (string) $request->query('q', ''),
        ]));
    }
}
