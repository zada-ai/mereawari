<?php

namespace Modules\Grocery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Http\Controllers\UserWeb\Concerns\RendersGroceryCustomerPage;

/**
 * @group Grocery-User-Web-Home
 *
 * Customer grocery website home (Inertia landing page).
 */
class HomeController extends Controller
{
    use RendersGroceryCustomerPage;

    /**
     * Render the customer grocery home page.
     */
    public function index(): Response
    {
        return Inertia::render('grocery/user-web/index', $this->customerPageProps());
    }
}
