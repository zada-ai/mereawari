<?php

namespace Modules\Ecommerce\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\UserWeb\Concerns\RendersEcommerceCustomerPage;

/**
 * @group Ecommerce-User-Web-Auth
 *
 * Marketplace customer website login page (Inertia).
 */
class CustomerAuthPageController extends Controller
{
    use RendersEcommerceCustomerPage;

    public function showLogin(): Response|RedirectResponse
    {
        // A signed-in customer has nothing to do here (the shared session is common to every module).
        if (auth()->check()) {
            return redirect()->route('ecommerce.user-web.home');
        }

        return $this->renderPage('ecommerce/user-web/login', [], null, 'Sign in');
    }
}
