<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Admin\SingleLandingHeader;
use Illuminate\Support\Facades\Schema;

/**
 * @group Storefront-Concerns
 *
 * Shared "footer" Inertia prop for customer storefront pages (Food, Grocery, ...),
 * sourced from the CMS landing-site header content (Play Store / App Store links,
 * quick links, copyright). Consumed by StorefrontLayout.vue (resources/js/Components).
 */
trait RendersStorefrontFooter
{
    /**
     * @return array{footer: array<string, mixed>}
     */
    protected function storefrontFooterProps(string $defaultTagline): array
    {
        $locale = (string) session('selectedLocale', 'en');
        $header = null;

        if (Schema::hasTable('single_landing_headers')) {
            $header = SingleLandingHeader::query()
                ->whereRaw('LOWER(locale) = ?', [strtolower($locale)])
                ->first() ?? SingleLandingHeader::query()->first();
        }

        if (! $header) {
            return ['footer' => $this->defaultStorefrontFooter($defaultTagline)];
        }

        return [
            'footer' => [
                'footer_para' => $header->footer_para,
                'footer_logo_url' => asset('storage/uploads/website/images/'.$header->footer_logo),
                'quick_links' => $header->quick_links,
                'compliance' => $header->compliance,
                'privacy' => $header->privacy,
                'terms' => $header->terms,
                'dmv' => $header->dmv,
                'user_app' => $header->user_app,
                'user_play' => $header->user_play,
                'user_play_link' => $header->user_play_link,
                'user_apple' => $header->user_apple,
                'user_apple_link' => $header->user_apple_link,
                'copy_rights' => $header->copy_rights,
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function defaultStorefrontFooter(string $defaultTagline): array
    {
        return [
            'footer_para' => $defaultTagline,
            'footer_logo_url' => null,
            'quick_links' => 'Quick Links',
            'compliance' => 'Compliance',
            'privacy' => 'Privacy Policy',
            'terms' => 'Terms & Conditions',
            'dmv' => 'DMV Check',
            'user_app' => 'User App',
            'user_play' => 'Play Store',
            'user_play_link' => '',
            'user_apple' => 'App Store',
            'user_apple_link' => '',
            'copy_rights' => null,
        ];
    }
}
