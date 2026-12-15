<?php

namespace Modules\Ecommerce\Http\Controllers\UserWeb;

use App\Http\Controllers\Concerns\ManagesCustomerProfile;
use App\Http\Controllers\Controller;
use Modules\Ecommerce\Http\Controllers\UserWeb\Concerns\RendersEcommerceCustomerPage;

/**
 * @group Ecommerce-User-Web-Profile
 *
 * Marketplace customer website profile page and updates (Inertia).
 */
class CustomerProfileController extends Controller
{
    use ManagesCustomerProfile;
    use RendersEcommerceCustomerPage;

    protected function profilePageComponent(): string
    {
        return 'ecommerce/user-web/profile';
    }

    protected function profileRouteName(): string
    {
        return 'ecommerce.user-web.profile';
    }

    protected function loginRouteName(): string
    {
        return 'ecommerce.user-web.login';
    }
}
