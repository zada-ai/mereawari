<?php

namespace Modules\FoodDelivery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\UserWeb\Concerns\RendersFoodCustomerPage;

/**
 * @group Food-User-Web-Auth
 *
 * Customer food website login page (Inertia).
 */
class CustomerAuthPageController extends Controller
{
    use RendersFoodCustomerPage;

    /**
     * Render the customer login page.
     */
    public function showLogin(): Response
    {
        return Inertia::render('food-delivery/user-web/login', $this->customerPageProps());
    }
}
