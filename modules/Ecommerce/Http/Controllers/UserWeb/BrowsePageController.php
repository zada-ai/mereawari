<?php

namespace Modules\Ecommerce\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\UserWeb\Concerns\RendersEcommerceCustomerPage;
use Modules\Ecommerce\Services\EcommerceSeoService;

/**
 * @group Ecommerce-User-Web-Browse
 *
 * Category tab, product listing and search shells. Filters live in the URL (q, category_id, brand_id, min_price,
 * max_price, in_stock, on_sale, sort) and the page sends them to /api/v1/ecommerce/products as they are.
 */
class BrowsePageController extends Controller
{
    use RendersEcommerceCustomerPage;

    public function categories(EcommerceSeoService $seo): Response
    {
        return $this->renderPage('ecommerce/user-web/categories/index', [], $seo->noindex('Categories'));
    }

    /** All products, a brand/seller/deal slice, or a search (`/products?q=...`). */
    public function listing(Request $request, EcommerceSeoService $seo): Response
    {
        // A bare listing is indexable; any filter, sort, search or page turns it into a near-duplicate, so those stay out.
        $filtered = $request->query() !== [];

        return $this->renderPage('ecommerce/user-web/products/index', ['categoryId' => null], $filtered ? null : $seo->home(), 'Products');
    }

    public function category(int $id, Request $request, EcommerceSeoService $seo): Response
    {
        $page = $seo->category($id);
        abort_if($page === null, 404, 'Category not found.');

        return $this->renderPage('ecommerce/user-web/products/index', ['categoryId' => $id, 'heading' => $page['title']], $request->query() === [] ? $page : null, 'Products');
    }
}
