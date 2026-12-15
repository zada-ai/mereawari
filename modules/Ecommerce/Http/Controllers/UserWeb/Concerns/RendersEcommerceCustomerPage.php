<?php

namespace Modules\Ecommerce\Http\Controllers\UserWeb\Concerns;

use App\Http\Controllers\Concerns\RendersCustomerAuthProps;
use App\Http\Controllers\Concerns\RendersStorefrontFooter;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ecommerce\Services\EcommerceLocationService;
use Modules\Ecommerce\Services\EcommerceSeoService;

/**
 * @group Ecommerce-User-Web-Concerns
 *
 * Shared Inertia props for the marketplace customer website pages (auth, footer, map key, saved location).
 * Pages are shells: their data comes from /api/v1/ecommerce/* in the browser, as in the customer app.
 */
trait RendersEcommerceCustomerPage
{
    use RendersCustomerAuthProps;
    use RendersStorefrontFooter;

    /**
     * Base Inertia props shared by all marketplace customer website pages.
     *
     * @param  array<string, mixed>  $extra
     * @return array<string, mixed>
     */
    protected function customerPageProps(array $extra = []): array
    {
        return array_merge([
            'moduleName' => config('ecommerce.customer_name', 'Marketplace'),
            'googleMapKey' => get_map_settings('google_map_key'),
            'savedLocation' => app(EcommerceLocationService::class)->resolve(),
            'currency' => get_settings('currency_symbol') ?: '₹',
        ], $this->customerAuthProps(), $this->storefrontFooterProps('Everything you need, delivered to your door.'), $extra);
    }

    /**
     * Render a page and hand the root view its SEO block, so crawlers and link previews get the title, canonical URL,
     * Open Graph tags and JSON-LD in the first HTML response (no script needed).
     *
     * @param  array<string, mixed>  $props
     * @param  array<string, mixed>|null  $seo  null = noindex
     */
    protected function renderPage(string $component, array $props = [], ?array $seo = null, string $title = 'Marketplace'): Response
    {
        return Inertia::render($component, $this->customerPageProps($props))
            ->withViewData(['pageSeo' => $seo ?? app(EcommerceSeoService::class)->noindex($title)]);
    }
}
