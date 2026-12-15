<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\LandingPage;

/** sitemap.xml for the public landing pages. */
class LandingSeoController extends BaseController
{
    public function sitemap()
    {
        $paths = array_merge(
            ['/', '/apply/vendor', '/apply/rider'],
            array_column(LandingPage::footerLinks(), 'url')
        );

        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";

        foreach (array_unique($paths) as $path) {
            $xml .= '  <url><loc>' . e(url($path)) . "</loc></url>\n";
        }

        $xml .= '</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
