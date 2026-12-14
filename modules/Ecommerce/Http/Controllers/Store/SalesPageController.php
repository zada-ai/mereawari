<?php

namespace Modules\Ecommerce\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Http\Controllers\Api\Concerns\AuthorizesStorePortal;
use Modules\Ecommerce\Http\Controllers\Store\Concerns\ResolvesStorePortal;

/**
 * @group Ecommerce-Store-Sales-Pages
 *
 * The seller web portal's order, return, earnings and review pages. The pages only render a shell: their data and
 * actions go through the same seller API controllers the store app uses (see the `data/*` routes), so a rule
 * lives in one place and the web portal can never allow more than the app does.
 */
class SalesPageController extends Controller
{
    use AuthorizesStorePortal;
    use ResolvesStorePortal;

    public function orders(): Response
    {
        return $this->page('ecommerce/store/orders', orders: true);
    }

    public function returns(): Response
    {
        return $this->page('ecommerce/store/returns', orders: true);
    }

    public function reviews(): Response
    {
        return $this->page('ecommerce/store/reviews', orders: true);
    }

    public function earnings(): Response
    {
        return $this->page('ecommerce/store/earnings', orders: true, reports: true);
    }

    private function page(string $component, bool $orders = false, bool $reports = false): Response
    {
        $portal = $this->authorizeStorePortal();
        if ($orders) {
            $this->authorizeStoreOrders($portal);
        }
        if ($reports) {
            $this->authorizeStoreReports($portal);
        }

        return Inertia::render($component, $this->portalPageProps());
    }
}
