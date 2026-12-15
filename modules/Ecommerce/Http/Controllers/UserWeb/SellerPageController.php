<?php

namespace Modules\Ecommerce\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\UserWeb\Concerns\RendersEcommerceCustomerPage;
use Modules\Ecommerce\Services\EcommerceSeoService;

/**
 * @group Ecommerce-User-Web-Seller
 *
 * Seller storefront shell.
 */
class SellerPageController extends Controller
{
    use RendersEcommerceCustomerPage;

    public function show(int $id, EcommerceSeoService $seo): Response
    {
        $page = $seo->seller($id);
        abort_if($page === null, 404, 'Seller not found.');

        return $this->renderPage('ecommerce/user-web/sellers/show', ['sellerId' => $id], $page);
    }
}
