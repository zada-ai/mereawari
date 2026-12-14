<?php

namespace App\Services\Landing;

use App\Models\Languages;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * Search and social-sharing tags for the public landing pages. They are rendered into the
 * HTML head by the app layout (crawlers and link previews do not run the Vue app), using the
 * defaults an admin sets in the "Search and sharing" section.
 */
class LandingSeo
{
    public function __construct(private LandingSectionCatalog $sections)
    {
    }

    /**
     * @param array{title?: ?string, description?: ?string, image?: ?string, path?: string, organization?: bool, logo?: ?string} $page
     */
    public function share(array $page, ?string $locale = null): void
    {
        $defaults = $this->sections->forLocale($locale)['seo'] ?? [];
        $siteName = function_exists('app_name') ? (app_name() ?: config('app.name')) : config('app.name');
        $path = '/' . ltrim($page['path'] ?? '/', '/');
        $isHome = $path === '/';

        $title = $page['title'] ?? $defaults['title'] ?? $siteName;
        $title = $isHome || $title === $siteName ? $title : $title . ' | ' . $siteName;

        $description = Str::limit(trim(preg_replace('/\s+/', ' ', strip_tags((string) ($page['description'] ?? $defaults['subtitle'] ?? '')))), 160, '');
        $image = $page['image'] ?? ($defaults['items'][0]['image_url'] ?? null);
        $canonical = url($path === '/' ? '/' : $path);

        $alternates = Languages::where('active', true)->pluck('code')->mapWithKeys(fn ($code) => [
            strtolower($code) => $canonical . (str_contains($canonical, '?') ? '&' : '?') . 'locale=' . strtolower($code),
        ])->all();

        $data = [
            'title' => $title,
            'description' => $description,
            'image' => $image,
            'url' => $canonical,
            'site_name' => $siteName,
            'locale' => str_replace('-', '_', (string) ($locale ?: app()->getLocale())),
            'alternates' => $alternates,
            'schema' => ($page['organization'] ?? false) ? array_filter([
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => $siteName,
                'url' => url('/'),
                'logo' => $page['logo'] ?? null,
                'description' => $description ?: null,
            ]) : null,
        ];

        View::share('landingSeo', $data);
    }
}
