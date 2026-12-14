<?php

namespace Modules\Grocery\Http\Controllers\UserWeb\Concerns;

use App\Http\Controllers\Concerns\RendersCustomerAuthProps;
use App\Http\Controllers\Concerns\RendersStorefrontFooter;
use Modules\Grocery\Services\LocationSessionService;

/**
 * @group Grocery-User-Web-Concerns
 *
 * Shared Inertia page props for customer grocery website pages (auth, footer, maps, location).
 */
trait RendersGroceryCustomerPage
{
    use RendersCustomerAuthProps;
    use RendersStorefrontFooter;

    /**
     * Base Inertia props shared by all customer grocery website pages.
     *
     * @return array<string, mixed>
     */
    protected function customerPageProps(): array
    {
        return array_merge([
            'moduleName' => config('grocery.name', 'Grocery'),
            'googleMapKey' => get_map_settings('google_map_key'),
            'savedLocation' => app(LocationSessionService::class)->get(),
        ], $this->customerAuthProps(), $this->storefrontFooterProps('Fresh groceries delivered to your door.'));
    }
}
