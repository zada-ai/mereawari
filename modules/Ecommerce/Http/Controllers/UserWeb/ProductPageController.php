<?php

namespace Modules\Ecommerce\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\UserWeb\Concerns\RendersEcommerceCustomerPage;
use Modules\Ecommerce\Services\EcommerceSeoService;

/**
 * @group Ecommerce-User-Web-Product
 *
 * Product page shell. Price, stock and delivery come from the API for the visitor's location; only the title, preview
 * image and structured data are written into the first response, for search engines and link previews.
 */
class ProductPageController extends Controller
{
    use RendersEcommerceCustomerPage;

    public function show(int $id, EcommerceSeoService $seo): Response
    {
        $page = $seo->product($id);
        abort_if($page === null, 404, 'Product not found.');

        return $this->renderPage('ecommerce/user-web/product/show', ['productId' => $id], $page);
    }
}
