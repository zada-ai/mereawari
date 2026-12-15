<?php

namespace Modules\Grocery\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Grocery\Http\Controllers\Store\Concerns\ResolvesStorePortal;

/**
 * @group Grocery-Store-Document-Hub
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
        return Inertia::render('grocery-delivery/store/documents', $this->portalPageProps());
    }
}
