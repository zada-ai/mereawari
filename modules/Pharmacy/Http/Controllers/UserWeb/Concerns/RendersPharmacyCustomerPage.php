<?php

namespace Modules\Pharmacy\Http\Controllers\UserWeb\Concerns;

use App\Http\Controllers\Concerns\RendersCustomerAuthProps;
use App\Http\Controllers\Concerns\RendersStorefrontFooter;
use Modules\Pharmacy\Services\LocationSessionService;

/**
 * @group Pharmacy-User-Web-Concerns
 *
 * Shared Inertia page props for customer pharmacy website pages (auth, footer, maps, location).
 */
trait RendersPharmacyCustomerPage
{
    use RendersCustomerAuthProps;
    use RendersStorefrontFooter;

    /**
     * Base Inertia props shared by all customer pharmacy website pages.
     *
     * @return array<string, mixed>
     */
    protected function customerPageProps(): array
    {
        return array_merge([
            'moduleName' => config('pharmacy.name', 'Pharmacy'),
            'googleMapKey' => get_map_settings('google_map_key'),
            'savedLocation' => app(LocationSessionService::class)->get(),
        ], $this->customerAuthProps(), $this->storefrontFooterProps('Fresh medicines delivered to your door.'));
    }
}
