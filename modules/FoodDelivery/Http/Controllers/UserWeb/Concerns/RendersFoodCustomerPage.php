<?php

namespace Modules\FoodDelivery\Http\Controllers\UserWeb\Concerns;

use App\Http\Controllers\Concerns\RendersCustomerAuthProps;
use App\Http\Controllers\Concerns\RendersStorefrontFooter;
use Modules\FoodDelivery\Services\LocationSessionService;

/**
 * @group Food-User-Web-Concerns
 *
 * Shared Inertia page props for customer food website pages (auth, footer, maps, location).
 */
trait RendersFoodCustomerPage
{
    use RendersCustomerAuthProps;
    use RendersStorefrontFooter;

    /**
     * Base Inertia props shared by all customer food website pages.
     *
     * @return array<string, mixed>
     */
    protected function customerPageProps(): array
    {
        return array_merge([
            'moduleName' => config('food-delivery.name', 'Food Delivery'),
            'googleMapKey' => get_map_settings('google_map_key'),
            'mapConfig' => app(\App\Services\Maps\MapConfigRepository::class)
                ->clientConfig()
                ->toArray(),
            'savedLocation' => app(LocationSessionService::class)->get(),
        ], $this->customerAuthProps(), $this->storefrontFooterProps('Order delicious food from restaurants near you.'));
    }
}
