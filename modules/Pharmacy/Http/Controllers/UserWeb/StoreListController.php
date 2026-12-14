<?php

namespace Modules\Pharmacy\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\UserWeb\Concerns\RendersPharmacyCustomerPage;
use Modules\Pharmacy\Models\PharmacyStoreTag;

/**
 * @group Pharmacy-User-Web-Stores
 *
 * Customer pharmacy website store listing (Inertia) with active store tags.
 */
class StoreListController extends Controller
{
    use RendersPharmacyCustomerPage;

    /**
     * Render the stores listing page with store tag filters.
     */
    public function index(): Response
    {
        $tags = PharmacyStoreTag::query()
            ->where('active', true)
            ->orderBy('sort_order')
            ->get(['id', 'name', 'image']);

        return Inertia::render('pharmacy/user-web/stores/index', array_merge($this->customerPageProps(), [
            'tags' => $tags,
        ]));
    }
}
