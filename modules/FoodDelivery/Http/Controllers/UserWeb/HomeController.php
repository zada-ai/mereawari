<?php

namespace Modules\FoodDelivery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\UserWeb\Concerns\RendersFoodCustomerPage;

/**
 * @group Food-User-Web-Home
 *
 * Customer food website home (Inertia landing page).
 */
class HomeController extends Controller
{
    use RendersFoodCustomerPage;

    /**
     * Render the customer food home page.
     */
    public function index(): Response
    {
        return Inertia::render('food-delivery/user-web/index', $this->customerPageProps());
    }
}
