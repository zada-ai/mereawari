<?php

namespace Modules\Pharmacy\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\UserWeb\Concerns\RendersPharmacyCustomerPage;

/**
 * @group Pharmacy-User-Web-Home
 *
 * Customer pharmacy website home (Inertia landing page).
 */
class HomeController extends Controller
{
    use RendersPharmacyCustomerPage;

    /**
     * Render the customer pharmacy home page.
     */
    public function index(): Response
    {
        return Inertia::render('pharmacy/user-web/index', $this->customerPageProps());
    }
}
