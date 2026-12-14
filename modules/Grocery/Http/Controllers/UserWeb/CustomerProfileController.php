<?php

namespace Modules\Grocery\Http\Controllers\UserWeb;

use App\Http\Controllers\Concerns\ManagesCustomerProfile;
use App\Http\Controllers\Controller;
use Modules\Grocery\Http\Controllers\UserWeb\Concerns\RendersGroceryCustomerPage;

/**
 * @group Grocery-User-Web-Profile
 *
 * Customer grocery website profile page and updates (Inertia).
 */
class CustomerProfileController extends Controller
{
    use ManagesCustomerProfile;
    use RendersGroceryCustomerPage;

    protected function profilePageComponent(): string
    {
        return 'grocery/user-web/profile';
    }

    protected function profileRouteName(): string
    {
        return 'grocery-delivery.user-web.profile';
    }

    protected function loginRouteName(): string
    {
        return 'grocery-delivery.user-web.login';
    }
}
