<?php

namespace Modules\FoodDelivery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\UserWeb\Concerns\RendersFoodCustomerPage;

/**
 * @group Food-User-Web-Cart
 *
 * Customer food website cart page (Inertia).
 */
class CartPageController extends Controller
{
    use RendersFoodCustomerPage;

    /**
     * Render the cart page.
     */
    public function index(): Response
    {
        return Inertia::render('food-delivery/user-web/cart/index', $this->customerPageProps());
    }
}
