<?php

namespace Modules\Ecommerce\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\UserWeb\Concerns\RendersEcommerceCustomerPage;

/**
 * @group Ecommerce-User-Web-Wishlist
 *
 * Wishlist page shell (guests see a sign-in prompt, as in the app).
 */
class WishlistPageController extends Controller
{
    use RendersEcommerceCustomerPage;

    public function index(): Response
    {
        return $this->renderPage('ecommerce/user-web/wishlist/index', [], null, 'Wishlist');
    }
}
