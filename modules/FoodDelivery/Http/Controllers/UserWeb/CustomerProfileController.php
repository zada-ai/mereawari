<?php

namespace Modules\FoodDelivery\Http\Controllers\UserWeb;

use App\Http\Controllers\Concerns\ManagesCustomerProfile;
use App\Http\Controllers\Controller;
use Modules\FoodDelivery\Http\Controllers\UserWeb\Concerns\RendersFoodCustomerPage;

/**
 * @group Food-User-Web-Profile
 *
 * Customer food website profile page and updates (Inertia).
 */
class CustomerProfileController extends Controller
{
    use ManagesCustomerProfile;
    use RendersFoodCustomerPage;

    protected function profilePageComponent(): string
    {
        return 'food-delivery/user-web/profile';
    }

    protected function profileRouteName(): string
    {
        return 'food-delivery.user-web.profile';
    }

    protected function loginRouteName(): string
    {
        return 'food-delivery.user-web.login';
    }
}
