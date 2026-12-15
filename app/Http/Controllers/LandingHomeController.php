<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\SharesLandingFooter;
use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\LandingPage;
use App\Models\Admin\Setting;
use App\Models\Admin\SingleLandingHeader;
use App\Models\Admin\SingleLandingPage;
use App\Models\Languages;
use App\Services\Landing\LandingModuleCatalog;
use App\Services\Landing\LandingSectionCatalog;
use App\Services\Landing\LandingSeo;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Public home page of the single-page landing site.
 */
class LandingHomeController extends BaseController
{
    use SharesLandingFooter;

    private const IMAGE_COLUMNS = [
        'hero_img_1', 'hero_img_2', 'hero_img_3', 'hero_img_4', 'hero_img_5',
        'adv_box1_img', 'adv_box2_img', 'adv_box3_img', 'adv_box4_img', 'adv_box5_img',
        'why_choose_img', 'about_img', 'ceo_img',
        'download_img1', 'download_img2', 'contact_img',
    ];

    public function homepage(Request $request)
    {
        $defaultLocale = Languages::where('default_status', true)->value('code') ?? 'en';
        $selectedLocale = $request->input('locale', session('selectedLocale', $defaultLocale));
        session(['selectedLocale' => $selectedLocale]);

        $singlelandingpage = SingleLandingPage::whereIn('locale', [$selectedLocale, $defaultLocale, 'en'])
            ->orderByRaw('FIELD(locale, ?, ?, ?)', [$selectedLocale, $defaultLocale, 'en'])
            ->first();
        $singlelandingHeader = SingleLandingHeader::whereIn('locale', [$selectedLocale, $defaultLocale, 'en'])
            ->orderByRaw('FIELD(locale, ?, ?, ?)', [$selectedLocale, $defaultLocale, 'en'])
            ->first();

        // With the landing site switched off, or nothing to show yet, visitors go to the login page.
        $landingEnabled = Setting::where('category', 'customization_settings')
            ->where('name', 'enable_landing_site')
            ->value('value');

        if ($landingEnabled == 0 || ! $singlelandingpage || ! $singlelandingHeader) {
            $adminRedirect = Setting::where('category', 'general')->where('name', 'admin_login')->value('value');

            return redirect()->route('login.{redirect}', ['redirect' => $adminRedirect]);
        }

        foreach (self::IMAGE_COLUMNS as $column) {
            $singlelandingpage->{$column . '_url'} = $singlelandingpage->$column
                ? asset('storage/uploads/website/images/' . $singlelandingpage->$column)
                : null;
        }

        $sections = app(LandingSectionCatalog::class)->forLocale($selectedLocale);
        $hero = $sections['hero'] ?? [];

        app(LandingSeo::class)->share([
            'path' => '/',
            'title' => $sections['seo']['title'] ?? $hero['title'] ?? null,
            'description' => $sections['seo']['subtitle'] ?? $hero['subtitle'] ?? null,
            'image' => $sections['seo']['items'][0]['image_url'] ?? ($hero['items'][0]['image_url'] ?? null),
            'organization' => true,
            'logo' => $singlelandingHeader->header_logo ? asset('storage/uploads/website/images/' . $singlelandingHeader->header_logo) : null,
        ], $selectedLocale);

        return Inertia::render('pages/landingpage/home', [
            'singlelandingpage' => $singlelandingpage,
            'singlelandingHeader' => $singlelandingHeader,
            'landingModules' => app(LandingModuleCatalog::class)->forLocale($selectedLocale),
            'landingSections' => $sections,
            'legalLinks' => LandingPage::footerLinks($selectedLocale),
            'footerContact' => $this->footerContact($selectedLocale),
            'locales' => Languages::where('active', true)->pluck('name', 'code'),
            'defaultLocale' => $defaultLocale,
            'selectedLocale' => $selectedLocale,
        ]);
    }
}
