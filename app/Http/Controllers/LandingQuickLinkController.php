<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Web\BaseController;
use App\Models\Admin\LandingPage;
use App\Models\Admin\LandingQuickLink;
use App\Models\Languages;
use Illuminate\Http\Request;

/**
 * Legal text for the mobile apps. Privacy, terms and compliance come from the landing CMS
 * (landing_pages); the DMV text is only served from the legacy landing_quicklinks table.
 */
class LandingQuickLinkController extends BaseController
{
    /**
     * Privacy Policy
     * @bodyParam locale string optional User Language
     */
    public function getPrivacyContent(Request $request)
    {
        return $this->cmsContent($request, 'privacy');
    }

    public function getTermsContent(Request $request)
    {
        return $this->cmsContent($request, 'terms');
    }

    public function getComplianceContent(Request $request)
    {
        return $this->cmsContent($request, 'compliance');
    }

    public function getDmvContent(Request $request)
    {
        $locale = $this->requestedLocale($request);
        $content = LandingQuickLink::where('locale', $locale)->value('dmv')
            ?? LandingQuickLink::where('locale', 'en')->value('dmv');

        if (! $content) {
            return response()->json(['error' => 'Content not found'], 404);
        }

        return response()->json(['dmv' => $content]);
    }

    private function cmsContent(Request $request, string $slug)
    {
        $content = LandingPage::contentFor($slug, $this->requestedLocale($request))?->body;

        if (! $content) {
            return response()->json(['error' => 'Content not found'], 404);
        }

        return response()->json([$slug => $content]);
    }

    private function requestedLocale(Request $request): string
    {
        $defaultLocale = Languages::where('default_status', true)->value('code') ?? 'en';

        return $request->input('locale', session('selectedLocale', $defaultLocale));
    }
}
