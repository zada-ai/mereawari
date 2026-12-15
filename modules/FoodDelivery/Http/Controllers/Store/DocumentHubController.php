<?php

namespace Modules\FoodDelivery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\FoodDelivery\Http\Controllers\Store\Concerns\ResolvesStorePortal;

/**
 * @group Food-Store-Document-Hub
 *
 * Store portal hub page linking owner and branch document flows.
 */
class DocumentHubController extends Controller
{
    use ResolvesStorePortal;

    /**
     * Render the documents hub page for the store portal.
     */
    public function index(): Response
    {
        return Inertia::render('food-delivery/store/documents', $this->portalPageProps());
    }
}
