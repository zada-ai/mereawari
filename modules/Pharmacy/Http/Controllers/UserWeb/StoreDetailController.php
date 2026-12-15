<?php

namespace Modules\Pharmacy\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Pharmacy\Http\Controllers\UserWeb\Concerns\RendersPharmacyCustomerPage;
use Modules\Pharmacy\Models\PharmacyStore;

/**
 * @group Pharmacy-User-Web-Store-Detail
 *
 * Customer pharmacy website store detail page (Inertia).
 */
class StoreDetailController extends Controller
{
    use RendersPharmacyCustomerPage;

    /**
     * Render the store detail page by store slug.
     */
    public function show(string $slug): Response
    {
        $store = PharmacyStore::query()
            ->where('slug', $slug)
            ->where('approve', true)
            ->where('active', true)
            ->firstOrFail();

        return Inertia::render('pharmacy/user-web/stores/show', array_merge($this->customerPageProps(), [
            'storeId' => $store->id,
            'storeSlug' => $store->slug,
            'storeName' => $store->name,
        ]));
    }
}
