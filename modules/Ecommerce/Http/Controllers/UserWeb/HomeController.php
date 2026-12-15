<?php

namespace Modules\Ecommerce\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\UserWeb\Concerns\RendersEcommerceCustomerPage;
use Modules\Ecommerce\Services\EcommerceSeoService;

/**
 * @group Ecommerce-User-Web-Home
 *
 * Marketplace customer website home (Inertia shell; the page loads /api/v1/ecommerce/home itself).
 */
class HomeController extends Controller
{
    use RendersEcommerceCustomerPage;

    public function index(EcommerceSeoService $seo): Response
    {
        return $this->renderPage('ecommerce/user-web/index', [], $seo->home());
    }
}
