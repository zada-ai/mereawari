<?php

namespace Modules\Pharmacy\Http\Controllers\UserWeb;

use App\Http\Controllers\Concerns\ManagesCustomerProfile;
use App\Http\Controllers\Controller;
use Modules\Pharmacy\Http\Controllers\UserWeb\Concerns\RendersPharmacyCustomerPage;

/**
 * @group Pharmacy-User-Web-Profile
 *
 * Customer pharmacy website profile page and updates (Inertia).
 */
class CustomerProfileController extends Controller
{
    use ManagesCustomerProfile;
    use RendersPharmacyCustomerPage;

    protected function profilePageComponent(): string
    {
        return 'pharmacy/user-web/profile';
    }

    protected function profileRouteName(): string
    {
        return 'pharmacy-delivery.user-web.profile';
    }

    protected function loginRouteName(): string
    {
        return 'pharmacy-delivery.user-web.login';
    }
}
