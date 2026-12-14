<?php

namespace Modules\Ecommerce\Http\Controllers\UserWeb;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;
use Modules\Ecommerce\Models\EcommerceCategory;
use Modules\Ecommerce\Models\EcommerceStore;
use Modules\Ecommerce\Services\EcommerceSeoService;

/**
 * @group Ecommerce-User-Web-Sitemap
 *
 * sitemap.xml for the marketplace website: home, categories, sellers and listed products (capped).
 */
class SitemapController extends Controller
{
    private const MAX_PRODUCTS = 5000;

    public function __invoke(EcommerceSeoService $seo): Response
    {
        $urls = [url('/ecommerce')];

        foreach (EcommerceCategory::query()->where('active', true)->pluck('id') as $id) {
            $urls[] = url('/ecommerce/c/'.$id);
        }
        foreach (EcommerceStore::query()->where('approve', true)->where('active', true)->pluck('id') as $id) {
            $urls[] = url('/ecommerce/sellers/'.$id);
        }
        foreach ($seo->listedProducts()->orderByDesc('id')->limit(self::MAX_PRODUCTS)->pluck('id') as $id) {
            $urls[] = url('/ecommerce/p/'.$id);
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $u) {
            $xml .= '<url><loc>'.htmlspecialchars($u, ENT_XML1).'</loc></url>';
        }
        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml']);
    }
}
