<?php

namespace Modules\Ecommerce\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\UserWeb\Concerns\RendersEcommerceCustomerPage;

/**
 * @group Ecommerce-User-Web-AfterSales
 *
 * Orders, order detail, tracking, returns and reviews shells. Every rule (who may cancel, return or review, and what it
 * costs) is the API's; the pages only show it. All private, so all noindex.
 */
class AfterSalesPageController extends Controller
{
    use RendersEcommerceCustomerPage;

    public function orders(): Response
    {
        return $this->renderPage('ecommerce/user-web/orders/index', [], null, 'My orders');
    }

    public function order(string $orderId): Response
    {
        return $this->renderPage('ecommerce/user-web/orders/show', ['orderId' => $orderId], null, 'Order');
    }

    public function track(string $orderId, int $subOrderId): Response
    {
        return $this->renderPage('ecommerce/user-web/orders/track', ['orderId' => $orderId, 'subOrderId' => $subOrderId], null, 'Track package');
    }

    public function returnRequest(int $subOrderId): Response
    {
        return $this->renderPage('ecommerce/user-web/returns/new', ['subOrderId' => $subOrderId], null, 'Return items');
    }

    public function returns(): Response
    {
        return $this->renderPage('ecommerce/user-web/returns/index', [], null, 'My returns');
    }

    public function returnDetail(int $id): Response
    {
        return $this->renderPage('ecommerce/user-web/returns/show', ['returnId' => $id], null, 'Return');
    }

    public function reviews(): Response
    {
        return $this->renderPage('ecommerce/user-web/reviews/index', [], null, 'My reviews');
    }

    public function writeReview(int $itemId): Response
    {
        return $this->renderPage('ecommerce/user-web/reviews/write', ['itemId' => $itemId], null, 'Write a review');
    }
}
