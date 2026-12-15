<?php

namespace Modules\Pharmacy\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\UserWeb\Concerns\RendersPharmacyCustomerPage;

/**
 * @group Pharmacy-User-Web-Cart
 *
 * Customer pharmacy website cart page (Inertia).
 */
class CartPageController extends Controller
{
    use RendersPharmacyCustomerPage;

    /**
     * Render the cart page.
     */
    public function index(): Response
    {
        return Inertia::render('pharmacy/user-web/cart/index', $this->customerPageProps());
    }
}
