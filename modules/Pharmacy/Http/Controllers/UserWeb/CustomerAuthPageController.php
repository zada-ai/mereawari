<?php

namespace Modules\Pharmacy\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\UserWeb\Concerns\RendersPharmacyCustomerPage;

/**
 * @group Pharmacy-User-Web-Auth
 *
 * Customer pharmacy website login page (Inertia).
 */
class CustomerAuthPageController extends Controller
{
    use RendersPharmacyCustomerPage;

    /**
     * Render the customer login page.
     */
    public function showLogin(): Response
    {
        return Inertia::render('pharmacy/user-web/login', $this->customerPageProps());
    }
}
