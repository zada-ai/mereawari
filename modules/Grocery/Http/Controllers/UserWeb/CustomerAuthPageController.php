<?php

namespace Modules\Grocery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Http\Controllers\UserWeb\Concerns\RendersGroceryCustomerPage;

/**
 * @group Grocery-User-Web-Auth
 *
 * Customer grocery website login page (Inertia).
 */
class CustomerAuthPageController extends Controller
{
    use RendersGroceryCustomerPage;

    /**
     * Render the customer login page.
     */
    public function showLogin(): Response
    {
        return Inertia::render('grocery/user-web/login', $this->customerPageProps());
    }
}
