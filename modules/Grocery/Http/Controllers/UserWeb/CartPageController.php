<?php

namespace Modules\Grocery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Http\Controllers\UserWeb\Concerns\RendersGroceryCustomerPage;

/**
 * @group Grocery-User-Web-Cart
 *
 * Customer grocery website cart page (Inertia).
 */
class CartPageController extends Controller
{
    use RendersGroceryCustomerPage;

    /**
     * Render the cart page.
     */
    public function index(): Response
    {
        return Inertia::render('grocery/user-web/cart/index', $this->customerPageProps());
    }
}
