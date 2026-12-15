<?php

namespace Modules\Courier\Http\Controllers\Web\Concerns;

use App\Http\Controllers\Concerns\SharesLandingFooter;
use App\Models\Admin\LandingPage;
use App\Models\Admin\SingleLandingHeader;
use App\Models\Languages;
use Illuminate\Http\Request;

/** The landing site's header, footer and language bar, shared by the public courier pages. */
trait WrapsLandingPage
{
    use SharesLandingFooter;

    /** @return array<string, mixed> */
    protected function shell(Request $request): array
    {
        $defaultLocale = Languages::where('default_status', true)->value('code') ?? 'en';
        $selectedLocale = $request->input('locale', session('selectedLocale', $defaultLocale));
        session(['selectedLocale' => $selectedLocale]);

        $headers = SingleLandingHeader::whereIn('locale', [$selectedLocale, $defaultLocale, 'en'])->get()->keyBy('locale');

        return [
            'singlelandingHeader' => $headers->get($selectedLocale) ?? $headers->get($defaultLocale) ?? $headers->get('en'),
            'legalLinks' => LandingPage::footerLinks($selectedLocale),
            'footerContact' => $this->footerContact($selectedLocale),
            'locales' => Languages::where('active', true)->pluck('name', 'code'),
            'defaultLocale' => $defaultLocale,
            'selectedLocale' => $selectedLocale,
        ];
    }
}
