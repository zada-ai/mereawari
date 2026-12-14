<?php

namespace Modules\FoodDelivery\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\UserWeb\Concerns\RendersFoodCustomerPage;
use Modules\FoodDelivery\Models\Cuisine;

/**
 * @group Food-User-Web-Restaurants
 *
 * Customer food website restaurant listing (Inertia) with active cuisines.
 */
class RestaurantController extends Controller
{
    use RendersFoodCustomerPage;

    /**
     * Render the restaurants listing page with cuisine filters.
     */
    public function index(): Response
    {
        $cuisines = Cuisine::query()
            ->where('active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'image']);

        return Inertia::render('food-delivery/user-web/restaurants/index', array_merge($this->customerPageProps(), [
            'cuisines' => $cuisines,
        ]));
    }
}
