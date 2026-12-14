<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SharesLandingFooter;
use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\LandingPage;
use App\Models\Admin\SingleLandingHeader;
use App\Models\Languages;
use App\Services\Landing\LandingSeo;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Public privacy / terms / compliance pages of the single-page landing site, rendered from
 * the landing CMS (landing_pages) in the visitor's language.
 */
class LandingLegalController extends BaseController
{
    use SharesLandingFooter;

    public function show(Request $request, string $slug)
    {
        $defaultLocale = Languages::where('default_status', true)->value('code') ?? 'en';
        $selectedLocale = $request->input('locale', session('selectedLocale', $defaultLocale));
        session(['selectedLocale' => $selectedLocale]);

        $content = LandingPage::contentFor($slug, $selectedLocale);

        abort_if($content === null, 404);

        $header = SingleLandingHeader::whereIn('locale', [$selectedLocale, $defaultLocale, 'en'])
            ->orderByRaw('FIELD(locale, ?, ?, ?)', [$selectedLocale, $defaultLocale, 'en'])
            ->first();

        app(LandingSeo::class)->share([
            'path' => '/' . $slug,
            'title' => $content->title,
            'description' => $content->body,
        ], $selectedLocale);

        return Inertia::render('pages/landingpage/legal', [
            'pageTitle' => $content->title,
            'pageBody' => $content->body,
            'singlelandingHeader' => $header,
            'legalLinks' => LandingPage::footerLinks($selectedLocale),
            'footerContact' => $this->footerContact($selectedLocale),
            'locales' => Languages::where('active', true)->pluck('name', 'code'),
            'defaultLocale' => $defaultLocale,
            'selectedLocale' => $selectedLocale,
        ]);
    }
}
