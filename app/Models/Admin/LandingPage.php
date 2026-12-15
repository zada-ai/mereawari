<?php

namespace App\Models\Admin;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LandingPage extends Model
{
    protected $table = 'landing_pages';

    protected $fillable = ['slug', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    /**
     * The active page for a slug in the best available language: requested, then the default
     * language, then English. Null when the page is missing or switched off.
     */
    public static function contentFor(string $slug, ?string $locale = null): ?LandingPageTranslation
    {
        $page = static::where('slug', $slug)->where('is_active', true)->first();

        if (! $page) {
            return null;
        }

        $default = strtolower(\App\Models\Languages::where('default_status', true)->value('code') ?? 'en');
        $translations = $page->translations->keyBy('locale');

        foreach (array_filter([strtolower((string) $locale), $default, 'en']) as $candidate) {
            $translation = $translations->get($candidate);

            if ($translation && trim(strip_tags((string) $translation->body)) !== '') {
                return $translation;
            }
        }

        return null;
    }

    /**
     * Footer links to the active legal pages, titled in the best available language.
     *
     * @return array<int, array{slug: string, title: string, url: string}>
     */
    public static function footerLinks(?string $locale = null): array
    {
        $default = strtolower(\App\Models\Languages::where('default_status', true)->value('code') ?? 'en');
        $chain = array_values(array_unique(array_filter([strtolower((string) $locale), $default, 'en'])));
        $links = [];

        foreach (static::with('translations')->where('is_active', true)->orderBy('id')->get() as $page) {
            $translations = $page->translations->keyBy('locale');

            foreach ($chain as $candidate) {
                $translation = $translations->get($candidate);

                if ($translation && trim(strip_tags((string) $translation->body)) !== '') {
                    $links[] = ['slug' => $page->slug, 'title' => $translation->title, 'url' => '/' . $page->slug];
                    break;
                }
            }
        }

        return $links;
    }

    public function translations(): HasMany
    {
        return $this->hasMany(LandingPageTranslation::class, 'landing_page_id');
    }
}
